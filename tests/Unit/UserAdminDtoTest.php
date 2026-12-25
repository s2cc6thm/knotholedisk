<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RainbowDrive\Admin\CardAdminService;
use RainbowDrive\Admin\EmailAdminService;
use RainbowDrive\Admin\Input\AdminAccountSaveInput;
use RainbowDrive\Admin\Input\AdminAnnouncementInput;
use RainbowDrive\Admin\Input\AdminCardCustomInput;
use RainbowDrive\Admin\Input\AdminCardQuery;
use RainbowDrive\Admin\Input\AdminEmailConfigInput;
use RainbowDrive\Admin\Input\AdminFileQuery;
use RainbowDrive\Admin\Input\AdminOrderReviewInput;
use RainbowDrive\Admin\Input\AdminSettingsInput;
use RainbowDrive\Admin\Input\AdminUserSaveInput;
use RainbowDrive\Admin\OrderAdminService;
use RainbowDrive\Admin\SettingsAdminService;
use RainbowDrive\Admin\UserAdminService;
use RainbowDrive\Billing\CardType;
use RainbowDrive\Core\ArraySessionStore;
use RainbowDrive\Http\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Tests\Support\FakeConnection;
use RainbowDrive\Tests\Support\FakeStorage;
use RainbowDrive\User\AccountCenterService;
use RainbowDrive\User\Input\RecycleActionInput;
use RainbowDrive\User\Input\UserCenterUpdateInput;
use RainbowDrive\User\Input\UserInboxPostInput;
use RainbowDrive\User\Input\UserLoginInput;
use RainbowDrive\User\Input\UserRegisterInput;
use RainbowDrive\User\Input\UserWalletPageQuery;
use RainbowDrive\User\Input\WithdrawalRequestInput;
use RainbowDrive\User\Upload\UploadPartInput;
use RainbowDrive\User\Upload\UploadPrecheckInput;
use RainbowDrive\User\UserContentService;
use RainbowDrive\User\UserInboxService;
use RainbowDrive\User\UserLoginService;
use RainbowDrive\User\UserRegistrationService;
use RainbowDrive\User\UserRecord;
use RainbowDrive\User\UserWalletService;
use RainbowDrive\User\UserCenterPageService;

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

        $part = UploadPartInput::fromRequest($this->request([], ['hash' => ' h ', 'chunk' => '2']));
        $this->assertSame('h', $part->hash);
        $this->assertSame(2, $part->chunk);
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
        $this->assertStringContainsString('UPDATE pre_user SET nickname=:nickname, email=:email', (string) $execCalls[0][1]);
        $this->assertSame('NewName', $execCalls[0][2][':nickname']);
    }

    public function testUserCenterPageServiceRejectsMissingCsrf(): void
    {
        $service = new UserCenterPageService(new FakeConnection(), []);
        $result = $service->handlePost(5, $this->user(), new UserCenterUpdateInput('update_profile', '', 'n', '', '', '', '', '', '', ''));
        $this->assertSame(-1, $result['code']);
        $this->assertSame('请求验证失败，请刷新页面重试', $result['msg']);
    }

    public function testUserInboxServiceRejectsInvalidCsrfForAjax(): void
    {
        $service = new UserInboxService(new FakeConnection(), []);
        $outcome = $service->handlePost(5, $this->user(), new UserInboxPostInput('compose', 'bad', 0, 's', 't', ''), true);
        $this->assertSame('json', $outcome['type']);
        $this->assertSame(403, $outcome['status']);
        $this->assertFalse($outcome['payload']['ok']);
    }

    public function testUserWalletServiceRejectsInvalidWithdrawalInputs(): void
    {
        $service = new UserWalletService(new FakeConnection(), []);
        $badCsrf = $service->applyWithdrawal(5, 'alice', new WithdrawalRequestInput('bad', '1234', 10.0, null), '1234');
        $this->assertSame('请求已失效，请刷新页面后重试', $badCsrf);

        $token = Security::csrfToken();
        $badCaptcha = $service->applyWithdrawal(5, 'alice', new WithdrawalRequestInput($token, '0000', 10.0, null), '1234');
        $this->assertSame('验证码错误', $badCaptcha);

        $badAmount = $service->applyWithdrawal(5, 'alice', new WithdrawalRequestInput($token, '1234', 0.0, null), '1234');
        $this->assertSame('请输入正确提现金额', $badAmount);

        $noFile = $service->applyWithdrawal(5, 'alice', new WithdrawalRequestInput($token, '1234', 10.0, null), '1234');
        $this->assertSame('请上传收款二维码', $noFile);
    }

    public function testUserContentServiceRejectsInvalidRecycleCsrf(): void
    {
        $service = new UserContentService(new FakeConnection(), [], new FakeStorage(), '127.0.0.1', new ArraySessionStore());
        $message = $service->handleRecyclePost(5, new RecycleActionInput('bad', 1, 'restore'));
        $this->assertSame('请求已过期，请刷新后重试。', $message);
    }

    public function testUserLoginAndRegistrationValidateEarlyInputs(): void
    {
        $token = Security::csrfToken();
        $_POST['csrf_token'] = $token;
        $login = new UserLoginService(new FakeConnection(), 'salt', new ArraySessionStore());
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
        $db->allRows['SELECT * FROM pre_user WHERE'] = [[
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
        $data = $service->listData(\RainbowDrive\Admin\Input\AdminUserListQuery::fromRequest($this->request(['kw' => ' bo ', 'page' => '2'])));
        $this->assertSame('bo', $data['kw']);
        $this->assertSame(1, $data['page']);
        $this->assertSame('bob', $data['rows'][0]['username']);
        $this->assertArrayNotHasKey('password', $data['rows'][0]);

        $db->rows['SELECT * FROM pre_user WHERE uid=:uid LIMIT 1'] = ['uid' => 2, 'username' => 'bob', 'u_storage_quota' => 1048576 * 2];
        $found = $service->find(2);
        $this->assertNotNull($found);
        $this->assertSame('bob', $found->username);
        $this->assertSame(2.0, $service->editData(2)['storageMb']);

        $db->rows['SELECT uid FROM pre_user WHERE username=:username LIMIT 1'] = false;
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
            if ($call[0] === 'exec' && str_contains((string) $call[1], 'REPLACE INTO pre_config')) {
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
        $db->rows['FROM pre_file_payment_order'] = [
            'id' => 5,
            'order_no' => 'F5',
            'buyer_uid' => 2,
            'payment_type' => 'delay',
            'status' => 'paid',
            'amount' => '10.00',
            'email' => 'u@example.com',
        ];
        $orders = new OrderAdminService($db, []);
        $msg = $orders->handleFileAction(new AdminOrderReviewInput(5, 'reject', ''), 'admin', 'Site');
        $this->assertSame('订单不存在、未提交审核或已经处理。', $msg);

        $db->rows['FROM pre_file_payment_order'] = [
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
