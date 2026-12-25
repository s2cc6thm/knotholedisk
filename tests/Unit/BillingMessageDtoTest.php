<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Admin\MessageAdminService;
use RainbowDrive\Api\ApiInput;
use RainbowDrive\Api\CloudApiMessages;
use RainbowDrive\Api\CloudApiPaymentHelper;
use RainbowDrive\Billing\CardCode;
use RainbowDrive\Billing\CardRecord;
use RainbowDrive\Billing\CardRedemptionRecord;
use RainbowDrive\Billing\CardRedemptionRepository;
use RainbowDrive\Billing\CardService;
use RainbowDrive\Billing\CardStatus;
use RainbowDrive\Billing\CardValidationResult;
use RainbowDrive\Billing\FilePaymentOrderRecord;
use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Billing\OrderService;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ProductStatus;
use RainbowDrive\Billing\ShopOrderRecord;
use RainbowDrive\Billing\ShopOrderRepository;
use RainbowDrive\Billing\ShopProductRecord;
use RainbowDrive\Billing\WithdrawQrService;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\File\FileRecord;
use RainbowDrive\Message\AdminConversationRecord;
use RainbowDrive\Message\MessageAvatar;
use RainbowDrive\Message\MessageDeleteResult;
use RainbowDrive\Message\MessageFormatter;
use RainbowDrive\Message\MessageRateResult;
use RainbowDrive\Message\MessageRecord;
use RainbowDrive\Message\MessageRole;
use RainbowDrive\Message\MessageService;
use RainbowDrive\Message\MessageThread;
use RainbowDrive\Message\MessageThreadLookup;
use RainbowDrive\Message\MessageUser;
use RainbowDrive\Message\UserConversationRecord;
use RainbowDrive\Tests\Support\FakeConnection;
use RainbowDrive\User\Upload\UploadedFile;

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
        $db->allRows['FROM pre_card_redeem'] = [
            ['card_code' => 'C1', 'addtime' => '2026-01-01 00:00:00'],
        ];
        $records = (new CardRedemptionRepository($db))->recentByUser(5, 5);
        $this->assertInstanceOf(CardRedemptionRecord::class, $records[0]);
        $this->assertSame('C1', $records[0]->toArray()['card_code']);
    }

    public function testOrderServiceCreateOrderAcceptsProductRecordAndPaymentType(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM pre_shop_order WHERE order_no'] = [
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
        $insert = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'INSERT INTO pre_shop_order')));
        $this->assertCount(1, $insert);
        $this->assertSame('delay', $insert[0][2][':payment_type']);
        $this->assertEquals(9.9, $insert[0][2][':amount']);
    }

    public function testPaymentSelectionAndShopOrderRepositoryReturnTypedValues(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM pre_shop_product WHERE id=:id AND status=1'] = [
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
        $db->rows['FROM pre_file_payment_order WHERE order_no'] = [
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
        $service = new FilePaymentService($db, [], true);
        $order = $service->createOrder($file, PaymentType::EPAY, 'alipay', 7);

        $this->assertNotNull($order);
        $this->assertSame(31, $order->id);
        $this->assertSame(PaymentType::EPAY, $order->paymentType);
        $this->assertSame(3.5, $order->amount);
        $insert = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'INSERT INTO pre_file_payment_order')));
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
        $pending = (new FilePaymentService($db2, [], true))->pendingDelayOrder(11, 7);
        $this->assertNotNull($pending);
        $this->assertSame(OrderStatus::PENDING_REVIEW, $pending->status);
    }

    public function testCardServiceRejectsExpiredCardThroughValidationResult(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM `pre_card`'] = [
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
        $this->assertStringContainsString('UPDATE pre_user_message SET is_read=1', $execCalls[0][1]);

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
}
