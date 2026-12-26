<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\MessageAdminService;
use KnotholeDisk\Api\ApiInput;
use KnotholeDisk\Api\CloudApiMessages;
use KnotholeDisk\Api\CloudApiPaymentHelper;
use KnotholeDisk\Billing\CardCode;
use KnotholeDisk\Billing\CardRecord;
use KnotholeDisk\Billing\CardRedemptionRecord;
use KnotholeDisk\Billing\CardRedemptionRepository;
use KnotholeDisk\Billing\CardService;
use KnotholeDisk\Billing\CardStatus;
use KnotholeDisk\Billing\CardValidationResult;
use KnotholeDisk\Billing\FilePaymentOrderRecord;
use KnotholeDisk\Billing\FilePaymentService;
use KnotholeDisk\Billing\OrderService;
use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ProductStatus;
use KnotholeDisk\Billing\ShopOrderRecord;
use KnotholeDisk\Billing\ShopOrderRepository;
use KnotholeDisk\Billing\ShopProductRecord;
use KnotholeDisk\Billing\WithdrawQrService;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\Message\AdminConversationRecord;
use KnotholeDisk\Message\MessageAvatar;
use KnotholeDisk\Message\MessageDeleteResult;
use KnotholeDisk\Message\MessageFormatter;
use KnotholeDisk\Message\MessageRateResult;
use KnotholeDisk\Message\MessageRecord;
use KnotholeDisk\Message\MessageRole;
use KnotholeDisk\Message\MessageService;
use KnotholeDisk\Message\MessageThread;
use KnotholeDisk\Message\MessageThreadLookup;
use KnotholeDisk\Message\MessageThreadRepository;
use KnotholeDisk\Message\MessageUser;
use KnotholeDisk\Message\UserConversationRecord;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\User\Upload\UploadedFile;

final class BillingMessageDtoTest extends TestCase
{
    public function testBillingRecordsRoundTripWithEnumsAndStatusHelpers(): void
    {
        $product = ShopProductRecord::fromRow([
            'id' => '3',
            'title' => '套餐',
            'description' => 'desc',
            'product_type' => 'storage',
            'storage_quota' => '1024',
            'traffic_quota' => '0',
            'price' => '9.90',
            'sort' => '2',
            'status' => '1',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-02 00:00:00',
        ]);
        $this->assertSame(ProductStatus::ACTIVE, $product->status);
        $this->assertTrue($product->isActive());
        $this->assertSame(9.9, $product->price);
        $this->assertSame(1, $product->toArray()['status']);

        $order = ShopOrderRecord::fromRow([
            'id' => '7',
            'order_no' => 'Q1',
            'uid' => '5',
            'product_id' => '3',
            'product_title' => '套餐',
            'product_type' => 'storage',
            'storage_quota' => '1024',
            'traffic_quota' => '0',
            'amount' => '9.90',
            'payment_type' => 'epay',
            'payment_method' => 'alipay',
            'status' => 'pending_review',
            'created_at' => '2026-01-01 00:00:00',
        ]);
        $this->assertSame(OrderStatus::PENDING_REVIEW, $order->status);
        $this->assertSame(PaymentType::EPAY, $order->paymentType);
        $this->assertSame('pending_review', $order->toArray()['status']);
        $this->assertSame('paid', $order->withStatus(OrderStatus::PAID)->toArray()['status']);

        $fileOrder = FilePaymentOrderRecord::fromRow([
            'id' => '9',
            'order_no' => 'F1',
            'file_id' => '11',
            'owner_uid' => '2',
            'buyer_uid' => '5',
            'buyer_token' => 'tok',
            'amount' => '3.50',
            'payment_type' => 'delay',
            'payment_method' => 'wxpay',
            'status' => 'pending_payment',
            'created_at' => '2026-01-01 00:00:00',
            'name' => 'a.zip',
            'hash' => 'abc',
        ]);
        $this->assertSame('tok', $fileOrder->buyerToken);
        $this->assertSame('a.zip', $fileOrder->fileName);
        $this->assertSame(PaymentType::DELAY, $fileOrder->paymentType);
        $this->assertSame('a.zip', $fileOrder->toArray()['name']);
        $this->assertSame(OrderStatus::PAID, $fileOrder->withStatus(OrderStatus::PAID)->status);

        $card = CardRecord::fromRow([
            'id' => '4',
            'card_code' => 'C1',
            'card_type' => 'storage',
            'storage_quota' => '1024',
            'traffic_quota' => '0',
            'status' => '1',
            'expire_days' => '7',
            'created_at' => '2026-01-01 00:00:00',
        ]);
        $this->assertSame(CardStatus::USED, $card->status);
        $this->assertSame(1, $card->statusValue());
        $this->assertSame(1, $card->toArray()['status']);

        $validationOk = CardValidationResult::valid($card);
        $this->assertTrue($validationOk->isValid());
        $this->assertSame('C1', $validationOk->toArray()['card']['card_code']);
        $validationBad = CardValidationResult::invalid(CardCode::EXPIRED, '卡密已过期');
        $this->assertSame('卡密已过期', $validationBad->toArray()['msg']);

        $db = new FakeConnection();
        $db->allRows['FROM kd_card WHERE used_uid=:uid'] = [
            ['card_code' => 'C1', 'addtime' => '2026-01-01 00:00:00'],
        ];
        $records = (new CardRedemptionRepository($db))->recentByUser(5, 5);
        $this->assertInstanceOf(CardRedemptionRecord::class, $records[0]);
        $this->assertSame('C1', $records[0]->toArray()['card_code']);
        $query = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'getAll' && str_contains((string) $call[1], 'FROM kd_card WHERE used_uid=:uid')))[0];
        $this->assertStringContainsString('status=:used', $query[1]);
        $this->assertSame([':uid' => 5, ':used' => CardStatus::USED->value], $query[2]);
    }

    public function testOrderServiceCreateOrderAcceptsProductRecordAndPaymentType(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_user WHERE uid=:uid FOR UPDATE'] = ['uid' => '7'];
        $db->rows['FROM kd_shop_order WHERE order_no'] = [
            'id' => '21',
            'order_no' => 'Q20260101000000ABCDEF12',
            'uid' => '7',
            'product_id' => '3',
            'product_title' => '套餐',
            'product_type' => 'storage',
            'storage_quota' => '1024',
            'traffic_quota' => '0',
            'amount' => '9.90',
            'payment_type' => 'delay',
            'payment_method' => 'alipay',
            'status' => 'pending_payment',
            'created_at' => '2026-01-01 00:00:00',
        ];
        $product = ShopProductRecord::fromRow([
            'id' => '3',
            'title' => '套餐',
            'product_type' => 'storage',
            'storage_quota' => '1024',
            'traffic_quota' => '0',
            'price' => '9.90',
            'status' => '1',
        ]);
        $order = (new OrderService($db, []))->createOrder(7, $product, PaymentType::DELAY, 'alipay');

        $this->assertNotNull($order);
        $this->assertSame('Q20260101000000ABCDEF12', $order->orderNo);
        $this->assertSame(OrderStatus::PENDING_PAYMENT, $order->status);
        $this->assertSame(PaymentType::DELAY, $order->paymentType);
        $insert = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'INSERT INTO kd_shop_order')));
        $this->assertCount(1, $insert);
        $this->assertSame('delay', $insert[0][2][':payment_type']);
        $this->assertEquals(9.9, $insert[0][2][':amount']);
    }

    public function testPaymentSelectionAndShopOrderRepositoryReturnTypedValues(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_shop_product WHERE id=:id AND status=1'] = [
            'id' => '3',
            'title' => '套餐',
            'product_type' => 'storage',
            'storage_quota' => '1024',
            'traffic_quota' => '0',
            'price' => '9.90',
            'status' => '1',
        ];
        $product = (new ShopOrderRepository($db))->activeProduct(3);
        $this->assertInstanceOf(ShopProductRecord::class, $product);
        $this->assertSame('套餐', $product->title);

        $helper = new CloudApiPaymentHelper(new FakeConnection(), [
            'shop_delay_enabled' => '1',
            'shop_delay_alipay_qr' => 'uploads/q.png',
        ]);
        $wallet = $helper->parsePayment('wallet');
        $this->assertSame(PaymentType::WALLET, $wallet->type);
        $this->assertNull($wallet->method);
        $delay = $helper->parsePayment('delay_alipay');
        $this->assertSame(PaymentType::DELAY, $delay->type);
        $this->assertSame('alipay', $delay->method);
    }

    public function testFilePaymentServiceCreateOrderAndPendingDelayReturnRecords(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_file_payment_order WHERE order_no'] = [
            'id' => '31',
            'order_no' => 'F20260101000000ABCDEF123456',
            'file_id' => '11',
            'owner_uid' => '2',
            'buyer_uid' => '7',
            'amount' => '3.50',
            'payment_type' => 'epay',
            'payment_method' => 'alipay',
            'status' => 'pending_payment',
            'created_at' => '2026-01-01 00:00:00',
        ];
        $file = FileRecord::fromRow([
            'id' => '11',
            'uid' => '2',
            'name' => 'paid.zip',
            'hash' => 'abcdef0123456789abcdef0123456789',
            'pay_enabled' => '1',
            'pay_price' => '3.50',
            'lifecycle_status' => 'active',
        ]);
        $service = new FilePaymentService($db, [], true, 'https://site.example/', new ArraySessionStore());
        $order = $service->createOrder($file, PaymentType::EPAY, 'alipay', 7);

        $this->assertNotNull($order);
        $this->assertSame(31, $order->id);
        $this->assertSame(PaymentType::EPAY, $order->paymentType);
        $this->assertSame(3.5, $order->amount);
        $insert = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'INSERT INTO kd_file_payment_order')));
        $this->assertCount(1, $insert);
        $this->assertSame('epay', $insert[0][2][':payment_type']);
        $this->assertSame(7, $insert[0][2][':buyer_uid']);

        $db2 = new FakeConnection();
        $db2->rows['WHERE file_id=:file_id'] = [
            'id' => '32',
            'order_no' => 'F2',
            'file_id' => '11',
            'owner_uid' => '2',
            'buyer_uid' => '7',
            'amount' => '3.50',
            'payment_type' => 'delay',
            'payment_method' => 'wxpay',
            'status' => 'pending_review',
            'created_at' => '2026-01-01 00:00:00',
        ];
        $pending = (new FilePaymentService($db2, [], true, 'https://site.example/', new ArraySessionStore()))->pendingDelayOrder(11, 7);
        $this->assertNotNull($pending);
        $this->assertSame(OrderStatus::PENDING_REVIEW, $pending->status);
    }

    public function testCardServiceRejectsExpiredCardThroughValidationResult(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM `kd_card`'] = [
            'card_code' => 'OLD',
            'card_type' => 'storage',
            'storage_quota' => '1024',
            'traffic_quota' => '0',
            'status' => '0',
            'expire_days' => '30',
            'used_time' => '2020-01-01 00:00:00',
        ];
        $result = (new CardService($db))->validateCardResult('OLD', 5);
        $this->assertFalse($result->isValid());
        $this->assertSame(CardCode::EXPIRED, $result->code);
        $this->assertSame('卡密已过期', $result->message);
    }

    public function testWithdrawQrServiceRequiresValidUploadedFileDto(): void
    {
        $file = new UploadedFile('qr.png', '/tmp/not-uploaded', 10, UPLOAD_ERR_INI_SIZE, 'image/png');
        try {
            WithdrawQrService::storeUpload($file);
            $this->fail('Expected BusinessException');
        } catch (BusinessException $e) {
            $this->assertSame('请上传收款二维码', $e->getMessage());
        }
    }

    public function testMessageRecordAndThreadValueObjects(): void
    {
        $root = MessageRecord::fromRow([
            'id' => '1',
            'sender_uid' => '5',
            'sender_role' => 'user',
            'recipient_uid' => '0',
            'recipient_role' => 'admin',
            'title' => '咨询',
            'content' => '你好',
            'reply_to' => null,
            'is_read' => '0',
            'is_deleted' => '0',
            'created_at' => '2026-01-01 10:00:00',
        ]);
        $reply = MessageRecord::fromRow([
            'id' => '2',
            'sender_uid' => '0',
            'sender_role' => 'admin',
            'recipient_uid' => '5',
            'recipient_role' => 'user',
            'title' => '回复',
            'content' => '已处理',
            'reply_to' => '1',
            'is_read' => '0',
            'is_deleted' => '1',
            'created_at' => '2026-01-02 11:00:00',
        ]);
        $this->assertSame(MessageRole::USER, $root->senderRole);
        $this->assertFalse($root->isRead);
        $this->assertSame(0, $root->recipientUid);
        $this->assertSame(1, $reply->replyTo);

        $thread = MessageThread::fromRecords([$root, $reply]);
        $this->assertSame(1, $thread->root()?->id);
        $this->assertSame(2, $thread->latest()?->id);
        $this->assertSame(2, $thread->count());
        $this->assertTrue($thread->hasRecipientRole(MessageRole::ADMIN));
        $this->assertTrue($thread->hasSenderRole(MessageRole::ADMIN));
        $this->assertTrue($thread->hasUnreadFor(MessageRole::USER, 5));
        $this->assertSame([2], $thread->unreadIdsFor(MessageRole::USER, 5));
        $this->assertSame(1, $thread->active()->count());
        $this->assertSame(1, $thread->latestByRecipientRole(MessageRole::ADMIN)?->id);

        $lookup = MessageThreadLookup::found($root, $thread);
        $this->assertTrue($lookup->ok);
        $failed = MessageThreadLookup::failed('not_found', 'missing', $root);
        $this->assertFalse($failed->ok);
        $this->assertSame($root, $failed->root);
        $delete = MessageDeleteResult::succeeded(1);
        $this->assertTrue($delete->ok);
        $this->assertSame(1, $delete->rootId);
        $rate = MessageRateResult::blocked('rate_limited', 'slow');
        $this->assertFalse($rate->allowed);
        $this->assertSame('slow', $rate->msg);
        $avatar = new MessageAvatar('', 'https://a', '管');
        $this->assertSame('https://a', $avatar->toArray()['url']);
        $this->assertSame('Nick', (new MessageUser(5, 'alice', 'Nick', ''))->displayName());
    }

    public function testMessageServiceLookupReadAndDeleteBranches(): void
    {
        $db = new FakeConnection();
        $db->rows['WHERE id=:id'] = [
            'id' => '10',
            'sender_uid' => '0',
            'sender_role' => 'admin',
            'recipient_uid' => '5',
            'recipient_role' => 'user',
            'title' => '通知',
            'content' => '内容',
            'reply_to' => null,
            'is_read' => '0',
            'is_deleted' => '0',
            'created_at' => '2026-01-01 10:00:00',
        ];
        $service = new MessageService($db, []);
        $lookup = $service->getThreadForUser(10, 5);
        $this->assertTrue($lookup->ok);
        $this->assertSame(10, $lookup->root?->id);
        $this->assertSame(1, $lookup->thread?->count());

        $marked = $service->markThreadRead(5, $lookup->thread ?? MessageThread::empty());
        $this->assertSame(1, $marked);
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'is_read=')));
        $this->assertCount(1, $execCalls);
        $this->assertStringContainsString('UPDATE kd_user_message SET is_read=1', $execCalls[0][1]);

        $deleted = $service->deleteThreadForUser(10, 5);
        $this->assertTrue($deleted->ok);
        $this->assertSame(10, $deleted->rootId);
        $deleteCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'is_deleted=')));
        $this->assertCount(1, $deleteCalls);

        $missingDb = new FakeConnection();
        $missing = (new MessageService($missingDb, []))->getThreadForUser(999, 5);
        $this->assertFalse($missing->ok);
        $this->assertSame('not_found', $missing->code);
    }

    public function testMessageFormatterBuildsTypedConversations(): void
    {
        $root = MessageRecord::fromRow([
            'id' => '1',
            'sender_uid' => '5',
            'sender_role' => 'user',
            'recipient_uid' => '0',
            'recipient_role' => 'admin',
            'title' => '管理员：咨询',
            'content' => '你好',
            'is_read' => '0',
            'is_deleted' => '0',
            'created_at' => '2026-01-01 10:00:00',
        ]);
        $reply = MessageRecord::fromRow([
            'id' => '2',
            'sender_uid' => '0',
            'sender_role' => 'admin',
            'recipient_uid' => '5',
            'recipient_role' => 'user',
            'title' => '回复',
            'content' => '已处理',
            'is_read' => '0',
            'is_deleted' => '0',
            'created_at' => '2026-01-02 11:00:00',
        ]);
        $thread = MessageThread::fromRecords([$root, $reply]);
        $adminAvatar = new MessageAvatar('12345', 'https://admin', '管');

        $userConversation = MessageFormatter::formatUserConversation(1, $thread, 5, $adminAvatar);
        $this->assertInstanceOf(UserConversationRecord::class, $userConversation);
        $array = $userConversation->toArray();
        $this->assertSame('咨询', $array['title']);
        $this->assertSame('已处理', $array['preview']);
        $this->assertTrue($array['unread']);
        $this->assertSame(2, $array['latest_id']);
        $this->assertSame('https://admin', $array['avatar_url']);

        $user = new MessageUser(5, 'alice', 'Nick', 'https://face');
        $adminConversation = MessageFormatter::formatAdminConversation(1, $thread, $user, 5);
        $this->assertInstanceOf(AdminConversationRecord::class, $adminConversation);
        $this->assertSame('Nick', $adminConversation->displayName);
        $this->assertSame(1, $adminConversation->count);
        $this->assertTrue($adminConversation->unread);
        $this->assertSame(1, $adminConversation->latestUser->id);
        $this->assertSame(2, $adminConversation->latest->id);
        $this->assertSame('https://face', $adminConversation->avatarUrl);
        $this->assertSame('N', $adminConversation->avatarChar);
        $this->assertContains('管理员：咨询', $adminConversation->searchParts);
        $this->assertSame($adminConversation, MessageFormatter::findAdminConversation([$adminConversation], 1));
    }

    public function testMessageAdminServiceSerializesTypedConversations(): void
    {
        $root = MessageRecord::fromRow([
            'id' => '1',
            'sender_uid' => '5',
            'sender_role' => 'user',
            'recipient_uid' => '0',
            'recipient_role' => 'admin',
            'title' => '咨询',
            'content' => '你好',
            'is_read' => '0',
            'is_deleted' => '0',
            'created_at' => '2026-01-01 10:00:00',
        ]);
        $thread = MessageThread::fromRecords([$root]);
        $conversation = MessageFormatter::formatAdminConversation(1, $thread, new MessageUser(5, 'alice', 'Nick', ''), 5);
        $service = new MessageAdminService(new FakeConnection(), []);
        $conversations = [$conversation];
        $this->assertSame(1, $service->unreadCount($conversations));
        $this->assertSame(1, $service->resolveInitialOpenId($conversations, 1));
        $this->assertSame(0, $service->resolveInitialOpenId($conversations, 99));
        $items = $service->listPayload($conversations);
        $this->assertSame(1, $items[0]['id']);
        $this->assertSame('Nick', $items[0]['display_name']);
        $this->assertSame('你好', $items[0]['preview']);
        $this->assertStringContainsString('nick', $items[0]['search']);
    }

    public function testCloudApiMessagesThreadUsesTypedLookupAndFormatsResponse(): void
    {
        $db = new FakeConnection();
        $db->rows['WHERE id=:id'] = [
            'id' => '10',
            'sender_uid' => '5',
            'sender_role' => 'user',
            'recipient_uid' => '0',
            'recipient_role' => 'admin',
            'title' => '管理员：咨询',
            'content' => '你好',
            'reply_to' => null,
            'is_read' => '0',
            'is_deleted' => '0',
            'created_at' => '2026-01-01 10:00:00',
        ];
        $response = (new CloudApiMessages($db, 5, []))->thread(ApiInput::fromArray(['conversation_id' => 10]));
        $this->assertSame(10, $response['conversation_id']);
        $this->assertSame('咨询', $response['title']);
        $this->assertSame(1, count($response['messages']));
        $this->assertSame('user', $response['messages'][0]['role']);
        $this->assertSame('你好', $response['messages'][0]['content']);
        $this->assertNull($response['messages'][0]['reply_to']);
        $this->assertSame(0, $response['messages'][0]['is_read']);
        $this->assertSame('2026-01-01 10:00:00', $response['messages'][0]['created_at']);
    }

    public function testMessageThreadRepositoryBatchesUserConversationQueries(): void
    {
        $rows = [];
        $define = static function (int $id, int $senderUid, string $senderRole, int $recipientUid, string $recipientRole, ?int $replyTo, string $title, string $content) use (&$rows): void {
            $rows[$id] = [
                'id' => (string) $id,
                'sender_uid' => (string) $senderUid,
                'sender_role' => $senderRole,
                'recipient_uid' => (string) $recipientUid,
                'recipient_role' => $recipientRole,
                'title' => $title,
                'content' => $content,
                'reply_to' => $replyTo === null ? null : (string) $replyTo,
                'is_read' => '0',
                'is_deleted' => '0',
                'created_at' => '2026-01-01 10:00:00',
            ];
        };
        $define(100, 5, 'user', 0, 'admin', null, '管理员：咨询一', 'root100');
        $define(101, 0, 'admin', 5, 'user', 100, '回复', 'reply101');
        $define(102, 0, 'admin', 5, 'user', 100, '回复', 'reply102');
        $define(103, 5, 'user', 0, 'admin', 101, '追问', 'reply103');
        $define(200, 5, 'user', 0, 'admin', null, '管理员：咨询二', 'root200');
        $define(201, 0, 'admin', 5, 'user', 200, '回复', 'reply201');
        $initial = [$rows[103], $rows[101], $rows[201], $rows[200]];
        $intValues = static function (?array $params): array {
            $values = [];
            foreach ($params ?? [] as $value) {
                $values[] = intval($value);
            }
            return $values;
        };
        $db = new FakeConnection();
        $db->rows['WHERE id=:id'] = static fn (string $sql, ?array $params = null): array => $rows[intval($params[':id'] ?? 0)] ?? [];
        $db->allRows['AND (recipient_uid=:uid'] = static fn (string $sql, ?array $params = null): array => $initial;
        $db->allRows['WHERE id IN ('] = static function (string $sql, ?array $params = null) use ($rows, $intValues): array {
            $ids = $intValues($params);
            $result = [];
            foreach ($rows as $id => $row) {
                if (in_array($id, $ids, true)) {
                    $result[] = $row;
                }
            }
            return $result;
        };
        $db->allRows['WHERE reply_to IN ('] = static function (string $sql, ?array $params = null) use ($rows, $intValues): array {
            $ids = $intValues($params);
            $result = [];
            foreach ($rows as $row) {
                if ($row['reply_to'] !== null && in_array(intval($row['reply_to']), $ids, true)) {
                    $result[] = $row;
                }
            }
            return $result;
        };
        $repo = new MessageThreadRepository($db);
        $conversations = $repo->userConversations(5);
        $this->assertCount(2, $conversations);
        $this->assertSame(200, $conversations[0]->id);
        $this->assertSame(201, $conversations[0]->latestId);
        $this->assertSame(100, $conversations[1]->id);
        $this->assertSame(103, $conversations[1]->latestId);
        $this->assertSame('reply103', $conversations[1]->preview);
        $this->assertSame('咨询一', $conversations[1]->title);
        $queries = array_values(array_filter($db->calls, static fn (array $call): bool => in_array($call[0], ['getRow', 'getAll', 'getColumn', 'query'], true)));
        $this->assertLessThanOrEqual(6, count($queries));
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('reply_to=:id', (string) $query[1]);
        }
        $db->calls = [];
        $thread = $repo->collectMessageThread(100, 5);
        $this->assertSame([100, 101, 102, 103], $thread->ids());
        $threadQueries = array_filter($db->calls, static fn (array $call): bool => in_array($call[0], ['getRow', 'getAll', 'getColumn', 'query'], true));
        $this->assertLessThanOrEqual(6, count($threadQueries));
    }

    public function testMessageThreadRepositoryBatchesAdminConversationQueries(): void
    {
        $rows = [];
        $define = static function (int $id, int $senderUid, string $senderRole, int $recipientUid, string $recipientRole, ?int $replyTo, string $title, string $content) use (&$rows): void {
            $rows[$id] = [
                'id' => (string) $id,
                'sender_uid' => (string) $senderUid,
                'sender_role' => $senderRole,
                'recipient_uid' => (string) $recipientUid,
                'recipient_role' => $recipientRole,
                'title' => $title,
                'content' => $content,
                'reply_to' => $replyTo === null ? null : (string) $replyTo,
                'is_read' => '0',
                'is_deleted' => '0',
                'created_at' => '2026-01-01 10:00:00',
            ];
        };
        $define(100, 5, 'user', 0, 'admin', null, '咨询', 'root100');
        $define(101, 0, 'admin', 5, 'user', 100, '回复', 'reply101');
        $define(102, 0, 'admin', 5, 'user', 100, '回复', 'reply102');
        $define(103, 5, 'user', 0, 'admin', 101, '追问', 'reply103');
        $seedRow = $rows[103];
        $seedRow['username'] = 'alice';
        $seedRow['nickname'] = 'Alice';
        $seedRow['faceimg'] = '';
        $intValues = static function (?array $params): array {
            $values = [];
            foreach ($params ?? [] as $value) {
                $values[] = intval($value);
            }
            return $values;
        };
        $db = new FakeConnection();
        $db->allRows['LEFT JOIN kd_user u'] = static fn (string $sql, ?array $params = null): array => [$seedRow];
        $db->allRows['WHERE id IN ('] = static function (string $sql, ?array $params = null) use ($rows, $intValues): array {
            $ids = $intValues($params);
            $result = [];
            foreach ($rows as $id => $row) {
                if (in_array($id, $ids, true)) {
                    $result[] = $row;
                }
            }
            return $result;
        };
        $db->allRows['WHERE reply_to IN ('] = static function (string $sql, ?array $params = null) use ($rows, $intValues): array {
            $ids = $intValues($params);
            $result = [];
            foreach ($rows as $row) {
                if ($row['reply_to'] !== null && in_array(intval($row['reply_to']), $ids, true)) {
                    $result[] = $row;
                }
            }
            return $result;
        };
        $repo = new MessageThreadRepository($db);
        $conversations = $repo->adminConversations();
        $this->assertCount(1, $conversations);
        $this->assertSame(100, $conversations[0]->id);
        $this->assertSame(5, $conversations[0]->uid);
        $this->assertSame('alice', $conversations[0]->username);
        $this->assertSame(103, $conversations[0]->latest->id);
        $this->assertSame(2, $conversations[0]->count);
        $queries = array_values(array_filter($db->calls, static fn (array $call): bool => in_array($call[0], ['getRow', 'getAll', 'getColumn', 'query'], true)));
        $this->assertLessThanOrEqual(8, count($queries));
        foreach ($queries as $query) {
            $this->assertStringNotContainsString('reply_to=:id', (string) $query[1]);
        }
    }
}
