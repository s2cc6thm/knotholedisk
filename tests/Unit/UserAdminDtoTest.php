<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\CardAdminService;
use KnotholeDisk\Admin\EmailAdminService;
use KnotholeDisk\Admin\Input\AdminAccountSaveInput;
use KnotholeDisk\Admin\Input\AdminAnnouncementInput;
use KnotholeDisk\Admin\Input\AdminCardCustomInput;
use KnotholeDisk\Admin\Input\AdminCardQuery;
use KnotholeDisk\Admin\Input\AdminEmailConfigInput;
use KnotholeDisk\Admin\Input\AdminFileQuery;
use KnotholeDisk\Admin\Input\AdminOrderReviewInput;
use KnotholeDisk\Admin\Input\AdminSettingsInput;
use KnotholeDisk\Admin\Input\AdminUserListQuery;
use KnotholeDisk\Admin\Input\AdminUserSaveInput;
use KnotholeDisk\Admin\OrderAdminService;
use KnotholeDisk\Admin\SettingsAdminService;
use KnotholeDisk\Admin\TrafficAdminService;
use KnotholeDisk\Admin\UserAdminService;
use KnotholeDisk\Billing\CardType;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;
use KnotholeDisk\User\AccountCenterService;
use KnotholeDisk\User\Input\RecycleActionInput;
use KnotholeDisk\User\Input\UserCenterUpdateInput;
use KnotholeDisk\User\Input\UserInboxPostInput;
use KnotholeDisk\User\Input\UserLoginInput;
use KnotholeDisk\User\Input\UserRegisterInput;
use KnotholeDisk\User\Input\UserWalletPageQuery;
use KnotholeDisk\User\Input\WithdrawalRequestInput;
use KnotholeDisk\User\Upload\UploadPartInput;
use KnotholeDisk\User\Upload\UploadPrecheckInput;
use KnotholeDisk\User\UserContentService;
use KnotholeDisk\User\UserInboxService;
use KnotholeDisk\User\UserLoginService;
use KnotholeDisk\User\UserRegistrationService;
use KnotholeDisk\User\UserRecord;
use KnotholeDisk\User\UserWalletService;
use KnotholeDisk\User\UserCenterPageService;

final class UserAdminDtoTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
        $_SERVER = [];
    }

    private function request(array $query = [], array $post = [], array $files = [], string $method = 'POST'): Request
    {
        return new Request(
            $method,
            '/index.php',
            '/',
            '',
            $query,
            $post,
            $files,
            ['sid' => 's'],
            [],
            new ArraySessionStore(),
            '127.0.0.1',
            'https://example.com/'
        );
    }

    private function user(): UserRecord
    {
        return UserRecord::fromRow([
            'uid' => 5,
            'username' => 'alice',
            'nickname' => 'Alice',
            'email' => 'a@example.com',
            'password' => password_hash('secret1', PASSWORD_DEFAULT),
            'level' => 1,
        ]);
    }

    public function testUserListUsesNoPerUserTrafficQueries(): void
    {
        $db = new FakeConnection();
        $db->allRows['SELECT * FROM kd_user WHERE'] = [
            ['uid' => 3, 'username' => 'one', 'nickname' => '一', 'u_traffic_quota' => 1200],
            ['uid' => 4, 'username' => 'two', 'nickname' => '二', 'u_traffic_quota' => 2400],
        ];
        $db->rows['SELECT COUNT(*) AS total'] = ['total' => 2, 'normal' => 2, 'banned' => 0, 'today' => 1];
        $db->columnValue = 2;
        $service = new UserAdminService($db, ['user_traffic_quota' => '1']);
        $result = $service->listData(new AdminUserListQuery('', -1, 1));
        $columnCalls = array_filter($db->calls, static fn (array $call): bool => $call[0] === 'getColumn');
        $this->assertCount(1, $columnCalls);
        $this->assertCount(3, $db->calls);
        $this->assertSame(2, $result['total']);
        $this->assertCount(2, $result['rows']);
        $this->assertSame(3, $result['rows'][0]['uid']);
        $this->assertSame('one', $result['rows'][0]['username']);
        $this->assertSame(1200, $result['rows'][0]['u_traffic_quota']);
        $this->assertSame('二', $result['rows'][1]['nickname']);
        $this->assertSame(2400, $result['rows'][1]['u_traffic_quota']);
        $this->assertSame(['total' => 2, 'normal' => 2, 'banned' => 0, 'today' => 1], $result['stats']);
    }

    public function testTrafficAdminAvatarKeepsChineseFirstCharacter(): void
    {
        $db = new FakeConnection();
        $db->allRows['FROM kd_user u INNER JOIN kd_file'] = [['uid' => 5, 'username' => 'alice', 'nickname' => '中文昵称', 'file_count' => 1, 'total_size' => 1024]];
        $service = new TrafficAdminService($db);
        $data = $service->pageData(1);
        $this->assertSame('中', $data['userTop'][0]['avatar_char']);
    }

    public function testAdminSettingsInputNormalizesArraysAndTracksPresence(): void
    {
        $input = AdminSettingsInput::fromRequest($this->request([], [
            'csrf_token' => 'x',
            'green_label_porn' => ['1', '2'],
            'site_icon' => 'fa-home',
            'verify_provider' => 'turnstile',
        ]));
        $this->assertSame('1,2', $input->greenLabelPorn);
        $this->assertSame('fa-home', $input->siteIcon);
        $this->assertSame('turnstile', $input->verifyProvider);
        $this->assertNull($input->adminQq);
        $this->assertSame('1,2', $input->values['green_label_porn']);
        $this->assertArrayNotHasKey('csrf_token', $input->values);
    }

    public function testFileAndCardQueriesNormalizeTypes(): void
    {
        $fileQuery = AdminFileQuery::fromRequest($this->request(['kw' => '  abc ', 'block' => '2', 'uid' => '5', 'folder_id' => '-3', 'page' => '0']));
        $this->assertSame('abc', $fileQuery->kw);
        $this->assertSame(2, $fileQuery->block);
        $this->assertSame(5, $fileQuery->uid);
        $this->assertSame(0, $fileQuery->folderId);
        $this->assertSame(1, $fileQuery->page);

        $cardQuery = AdminCardQuery::fromRequest($this->request(['status' => '2', 'type' => 'vip']));
        $this->assertSame(2, $cardQuery->status);
        $this->assertSame('vip', $cardQuery->type);
        $this->assertSame(-1, AdminCardQuery::fromRequest($this->request())->status);
    }

    public function testWithdrawalAndUploadInputsNormalizeFilesAndDefaults(): void
    {
        $withdrawal = WithdrawalRequestInput::fromRequest($this->request([], [
            'csrf_token' => 'token',
            'captcha' => ' 1234 ',
            'amount' => '12.3',
        ], [
            'qr' => ['name' => 'qr.png', 'tmp_name' => '/tmp/qr.png', 'size' => 10, 'error' => 0, 'type' => 'image/png'],
        ]));
        $this->assertSame(12.3, $withdrawal->amount);
        $this->assertSame('1234', $withdrawal->captcha);
        $this->assertNotNull($withdrawal->qrFile);
        $this->assertSame('qr.png', $withdrawal->qrFile->name);

        $precheck = UploadPrecheckInput::fromRequest($this->request([], ['name' => 'a.txt', 'hash' => 'h', 'size' => '12']));
        $this->assertSame(12, $precheck->size);
        $this->assertSame(1, $precheck->show);
        $this->assertSame(0, $precheck->isPwd);
        $this->assertSame(0, $precheck->folderId);

        $part = UploadPartInput::fromRequest($this->request([], ['hash' => ' h ', 'chunk' => '2', 'upload_id' => ' u ']));
        $this->assertSame('h', $part->hash);
        $this->assertSame(2, $part->chunk);
        $this->assertSame('u', $part->uploadId);
        $this->assertNull($part->file);
    }

    public function testUserInputsBindRequestValues(): void
    {
        $center = UserCenterUpdateInput::fromRequest($this->request([], [
            'action' => ' update_profile ',
            'csrf_token' => 'c',
            'nickname' => 'nick',
            'email' => 'n@example.com',
        ]));
        $this->assertSame('update_profile', $center->action);
        $this->assertSame('c', $center->csrfToken);
        $this->assertSame('nick', $center->nickname);

        $inbox = UserInboxPostInput::fromRequest($this->request([], [
            'action' => 'reply',
            'csrf_token' => 'c',
            'id' => '7',
            'content' => ' hello ',
            'verify_payload' => 'vp',
        ]));
        $this->assertSame(7, $inbox->id);
        $this->assertSame('hello', $inbox->content);
        $this->assertSame('vp', $inbox->humanVerifyPayload);
        $this->assertSame(7, $inbox->replyInput()->id);

        $wallet = UserWalletPageQuery::fromRequest($this->request(['ledger_page' => '2', 'withdraw_page' => '3', 'tab' => 'x', 'bad' => ['a']]));
        $this->assertSame(2, $wallet->ledgerPage);
        $this->assertSame(3, $wallet->withdrawPage);
        $this->assertSame('x', $wallet->filteredQuery['tab']);
        $this->assertArrayNotHasKey('bad', $wallet->filteredQuery);
    }

    public function testUserRecordSerializesWithoutPassword(): void
    {
        $record = $this->user();
        $array = $record->toArray();
        $this->assertSame(5, $array['uid']);
        $this->assertSame('alice', $array['username']);
        $this->assertArrayNotHasKey('password', $array);
    }

    public function testAccountCenterServiceValidatesAndUpdatesProfile(): void
    {
        $db = new FakeConnection();
        $service = new AccountCenterService($db, [], 5, $this->user(), false, new ArraySessionStore());
        $empty = $service->handleAction('update_profile', new UserCenterUpdateInput('update_profile', '', '', '', '', '', '', '', '', ''));
        $this->assertSame(-1, $empty['code']);
        $this->assertSame('昵称不能为空', $empty['msg']);

        $ok = $service->handleAction('update_profile', new UserCenterUpdateInput('update_profile', '', 'NewName', 'new@example.com', '', '', '', '', '', ''));
        $this->assertSame(0, $ok['code']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('UPDATE kd_user SET nickname=:nickname, email=:email', (string) $execCalls[0][1]);
        $this->assertSame('NewName', $execCalls[0][2][':nickname']);
    }

    public function testUserWalletServiceRejectsInvalidWithdrawalInputs(): void
    {
        $service = new UserWalletService(new FakeConnection(), []);
        $badCaptcha = $service->applyWithdrawal(5, 'alice', new WithdrawalRequestInput('', '0000', 10.0, null), '1234');
        $this->assertSame('验证码错误', $badCaptcha);

        $badAmount = $service->applyWithdrawal(5, 'alice', new WithdrawalRequestInput('', '1234', 0.0, null), '1234');
        $this->assertSame('请输入正确提现金额', $badAmount);

        $noFile = $service->applyWithdrawal(5, 'alice', new WithdrawalRequestInput('', '1234', 10.0, null), '1234');
        $this->assertSame('请上传收款二维码', $noFile);
    }

    public function testUserLoginAndRegistrationValidateEarlyInputs(): void
    {
        $login = new UserLoginService(new FakeConnection(), 'salt', new ArraySessionStore(), SYS_KEY);
        $result = $login->handleLogin(new UserLoginInput('', '', false, ''), '127.0.0.1');
        $this->assertSame(-1, $result['code']);
        $this->assertSame('请输入用户名和密码', $result['msg']);

        $registration = new UserRegistrationService(new FakeConnection(), '127.0.0.1', new ArraySessionStore());
        $reg = $registration->register(new UserRegisterInput('', '', '', '', '', ''));
        $this->assertSame(-1, $reg['code']);
        $this->assertSame('请输入用户名', $reg['msg']);
    }

    public function testUserAdminServiceMapsRecordsAndSavesEdits(): void
    {
        $db = new FakeConnection();
        $db->columnValue = static function (string $sql): int {
            return 1;
        };
        $db->allRows['SELECT * FROM kd_user WHERE'] = [[
            'uid' => 2,
            'username' => 'bob',
            'nickname' => 'Bob',
            'email' => 'b@example.com',
            'password' => 'hash',
            'level' => 1,
            'enable' => 1,
            'addtime' => '2026-01-01',
        ]];
        $service = new UserAdminService($db);
        $data = $service->listData(\KnotholeDisk\Admin\Input\AdminUserListQuery::fromRequest($this->request(['kw' => ' bo ', 'page' => '2'])));
        $this->assertSame('bo', $data['kw']);
        $this->assertSame(1, $data['page']);
        $this->assertSame('bob', $data['rows'][0]['username']);
        $this->assertArrayNotHasKey('password', $data['rows'][0]);

        $db->rows['SELECT * FROM kd_user WHERE uid=:uid LIMIT 1'] = ['uid' => 2, 'username' => 'bob', 'u_storage_quota' => 1048576 * 2];
        $found = $service->find(2);
        $this->assertNotNull($found);
        $this->assertSame('bob', $found->username);
        $this->assertSame(2.0, $service->editData(2)['storageMb']);

        $db->rows['SELECT uid FROM kd_user WHERE username=:username LIMIT 1'] = false;
        $saved = $service->saveEdit('add', 0, new AdminUserSaveInput('newuser', 'New', 'pass123', 'n@example.com', 1, 1.5, 2.5, true));
        $this->assertTrue($saved['ok']);
        $this->assertSame('./user.php', $saved['redirect']);
    }

    public function testAdminSettingsServiceRejectsInvalidAndSavesNormalizedValues(): void
    {
        $db = new FakeConnection();
        $service = new SettingsAdminService($db);
        try {
            $service->saveAll(AdminSettingsInput::fromRequest($this->request([], ['site_icon' => 'bad icon'])));
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('图标名称格式无效', $e->getMessage());
        }

        $input = AdminSettingsInput::fromRequest($this->request([], [
            'site_icon' => ' fa-home ',
            'admin_qq' => '12345',
            'verify_provider' => 'turnstile',
            'turnstile_sitekey' => 'site',
            'turnstile_secretkey' => 'secret',
            'message_rate_limit' => '05',
            'ip_type' => '1',
            'trusted_proxy_ips' => "127.0.0.1, 10.0.0.1",
            'green_label_porn' => ['a', 'b'],
        ]));
        $service->saveAll($input);
        $saved = [];
        foreach ($db->calls as $call) {
            if ($call[0] === 'exec' && str_contains((string) $call[1], 'REPLACE INTO kd_config')) {
                $saved[$call[2][':k']] = $call[2][':v'];
            }
        }
        $this->assertSame('fa-home', $saved['site_icon']);
        $this->assertSame('5', $saved['message_rate_limit']);
        $this->assertSame('1', $saved['ip_type']);
        $this->assertSame('127.0.0.1,10.0.0.1', $saved['trusted_proxy_ips']);
        $this->assertSame('a,b', $saved['green_label_porn']);
    }

    public function testAdminServicesValidateCardEmailOrderAndAnnouncementInputs(): void
    {
        $cardService = new CardAdminService(new FakeConnection());
        $badCount = $cardService->createCustom(new AdminCardCustomInput(CardType::STORAGE, 10, 0, 0, '', 1, 0));
        $this->assertFalse($badCount['ok']);
        $this->assertSame('生成数量必须在1-100之间', $badCount['msg']);
        $badQuota = $cardService->createCustom(new AdminCardCustomInput(CardType::STORAGE, 0, 0, 0, '', 1, 1));
        $this->assertSame('存储空间卡密必须设置存储配额', $badQuota['msg']);
        $ok = $cardService->createCustom(new AdminCardCustomInput(CardType::BOTH, 10, 20, 7, '<b>x</b>', 1, 2));
        $this->assertTrue($ok['ok']);
        $this->assertSame(2, $ok['count']);

        $email = new EmailAdminService(new FakeConnection());
        $result = $email->saveConfig(new AdminEmailConfigInput('', 0, '', '', '', '', '', false));
        $this->assertSame(-1, $result['code']);
        $this->assertSame('请填写完整配置信息', $result['msg']);

        $db = new FakeConnection();
        $db->rows['FROM kd_file_payment_order'] = [
            'id' => 5,
            'order_no' => 'F5',
            'buyer_uid' => 2,
            'payment_type' => 'delay',
            'status' => 'paid',
            'amount' => '10.00',
            'email' => 'u@example.com',
        ];
        $orders = new OrderAdminService($db, [], 'https://site.example/', new ArraySessionStore());
        $msg = $orders->handleFileAction(new AdminOrderReviewInput(5, 'reject', ''), 'admin', 'Site');
        $this->assertSame('订单不存在、未提交审核或已经处理。', $msg);

        $db->rows['FROM kd_file_payment_order'] = [
            'id' => 5,
            'order_no' => 'F5',
            'buyer_uid' => 2,
            'payment_type' => 'delay',
            'status' => 'pending_review',
            'amount' => '10.00',
            'email' => 'u@example.com',
        ];
        $noReason = $orders->handleFileAction(new AdminOrderReviewInput(5, 'reject', ''), 'admin', 'Site');
        $this->assertSame('请填写不通过原因', $noReason);

        $announcement = AdminAnnouncementInput::fromRequest($this->request([], ['title' => 'T', 'content' => 'C', 'type' => '1', 'status' => '1', 'sort' => '2']));
        $this->assertSame('T', $announcement->title);
        $this->assertNull($announcement->startTime);

        $account = AdminAccountSaveInput::fromRequest($this->request([], ['user' => 'admin', 'oldpwd' => 'o', 'newpwd' => 'n', 'newpwd2' => 'n']));
        $this->assertSame('admin', $account->user);
        $this->assertSame('n', $account->newPwd2);
    }
}
