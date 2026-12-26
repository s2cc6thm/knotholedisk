<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\User\Input\OAuthCallbackInput;
use KnotholeDisk\User\OAuth\OAuthAccountLinker;
use KnotholeDisk\User\OAuth\OAuthProfileClient;
use KnotholeDisk\User\OAuth\OAuthStateService;
use KnotholeDisk\User\UserAuthRepository;
use KnotholeDisk\User\UserOAuthService;

final class OAuthServiceSplitTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        unset($_COOKIE['user_token']);
    }

    public function testStateServicePersistsValidatesAndClearsCallbackContext(): void
    {
        $store = new ArraySessionStore();
        $service = new OAuthStateService($store, SYS_KEY);

        $this->assertTrue($service->supports('qq'));
        $this->assertTrue($service->supports('wx'));
        $this->assertFalse($service->supports('github'));
        $this->assertSame('QQ', $service->label('qq'));
        $this->assertSame('微信', $service->label('wx'));

        $service->persist('wx', 'state-123', 'bind', 'quick_register');
        $this->assertSame('bind', $store->get('bind_mode'));
        $this->assertSame('wx', $store->get('Oauth_type'));
        $this->assertSame('state-123', $store->get('Oauth_state'));
        $this->assertSame('quick_register', $store->get('Oauth_flow'));

        $ctx = $service->callbackContext();
        $this->assertIsArray($ctx);
        $this->assertSame('state-123', $ctx['state']);
        $this->assertSame('wx', $ctx['type']);
        $this->assertSame('bind', $service->resolveContextValue($ctx, 'bind_mode', 'bind_mode'));
        $this->assertSame('quick_register', $service->resolveContextValue($ctx, 'flow', 'Oauth_flow'));

        $valid = new OAuthCallbackInput('code', 'state-123', 'wx');
        $this->assertTrue($service->verifyCallbackState($valid, $ctx));
        $this->assertFalse($service->verifyCallbackState(new OAuthCallbackInput('code', 'other', 'wx'), $ctx));
        $this->assertSame('wx', $service->resolveType(new OAuthCallbackInput('code', 'state-123', 'github'), $ctx));
        $this->assertSame('wx', $service->resolveType(new OAuthCallbackInput('code', null, null), $ctx));

        $service->clear();
        $this->assertNull($store->get('Oauth_state'));
        $this->assertNull($store->get('bind_mode'));
        $this->assertNull($store->get('Oauth_flow'));
        $this->assertSame('', $store->getCookie('clogin_ctx'));
    }

    public function testStateServiceFallsBackToSessionValuesWithoutCookieContext(): void
    {
        $store = new ArraySessionStore();
        $store->set('Oauth_state', 'session-state');
        $store->set('Oauth_type', 'wx');
        $store->set('Oauth_flow', 'quick_register');
        $service = new OAuthStateService($store, SYS_KEY);

        $this->assertNull($service->callbackContext());
        $this->assertTrue($service->verifyCallbackState(new OAuthCallbackInput('code', 'session-state', null), null));
        $this->assertFalse($service->verifyCallbackState(new OAuthCallbackInput('code', 'wrong', null), null));
        $this->assertSame('wx', $service->resolveType(new OAuthCallbackInput('code', null, null), null));
        $this->assertSame('quick_register', $service->resolveContextValue(null, 'flow', 'Oauth_flow'));
    }

    public function testProfileClientReportsConfigurationAndNormalizesProfiles(): void
    {
        $missing = new OAuthProfileClient([], 'https://site.example', new ArraySessionStore());
        $this->assertFalse($missing->isConfigured());
        $partial = new OAuthProfileClient(['login_apiurl' => 'https://api.example'], 'https://site.example', new ArraySessionStore());
        $this->assertFalse($partial->isConfigured());

        $client = new OAuthProfileClient([
            'login_apiurl' => 'https://api.example',
            'login_appid' => 'app-id',
            'login_appkey' => 'app-key',
        ], 'https://site.example', new ArraySessionStore());
        $this->assertTrue($client->isConfigured());

        $profile = $client->normalizeProfile([
            'code' => 0,
            'social_uid' => 'openid-1',
            'nickname' => '-',
            'faceimg' => 'https://img.example/avatar.png',
        ], 'QQ');
        $this->assertSame('openid-1', $profile['openid']);
        $this->assertSame('QQ用户', $profile['nickname']);
        $this->assertSame('https://img.example/avatar.png', $profile['faceimg']);

        $missingOpenid = $client->normalizeProfile(['code' => 0], '微信');
        $this->assertSame('获取微信账号标识失败', $missingOpenid['error']);

        $failed = $client->normalizeProfile([
            'code' => 1,
            'errcode' => '<bad>',
            'msg' => 'denied & rejected',
        ], 'QQ');
        $this->assertStringContainsString('&lt;bad&gt;', (string) $failed['error']);
        $this->assertStringContainsString('denied &amp; rejected', (string) $failed['error']);

        $unknown = $client->normalizeProfile([], 'QQ');
        $this->assertSame('获取登录数据失败', $unknown['error']);
    }

    public function testServiceValidationPathsRemainCompatible(): void
    {
        $service = new UserOAuthService(
            new FakeConnection(),
            [],
            'https://site.example',
            'hash',
            new ArraySessionStore(),
            SYS_KEY
        );

        $this->assertSame(['code' => -1, 'msg' => 'no type'], $service->connect('', null, null));
        $this->assertSame(['code' => -1, 'msg' => 'no valid type'], $service->connect('github', null, null));
        $this->assertSame(['code' => -1, 'msg' => 'no valid flow'], $service->connect('qq', null, 'unknown'));
        $this->assertSame(['code' => -1, 'msg' => '未配置好快捷登录接口信息'], $service->connect('qq', null, null));
    }

    public function testCallbackRejectsStateMismatchBeforeFetchingProfile(): void
    {
        $store = new ArraySessionStore();
        $state = new OAuthStateService($store, SYS_KEY);
        $state->persist('qq', 'expected-state', null, null);

        $service = new UserOAuthService(
            new FakeConnection(),
            [],
            'https://site.example',
            'hash',
            $store,
            SYS_KEY
        );
        $result = $service->handleCallback(new OAuthCallbackInput('bad-code', 'wrong-state', 'qq'), 0);

        $this->assertSame('sysmsg', $result['action']);
        $this->assertStringContainsString('state does not match', (string) $result['message']);
    }

    public function testAccountLinkerBindSuccessAndFailurePaths(): void
    {
        $db = new FakeConnection();
        $store = new ArraySessionStore();
        $state = new OAuthStateService($store, SYS_KEY);
        $linker = new OAuthAccountLinker(new UserAuthRepository($db), $store, [], 'hash', $state, SYS_KEY);

        $state->persist('qq', 'state', 'bind', null);
        $guestResult = $linker->bind(0, 'qq', 'QQ', 'openid-1', 'face.png');
        $this->assertSame('sysmsg', $guestResult['action']);
        $this->assertNull($store->get('Oauth_state'));

        $state->persist('qq', 'state', 'bind', null);
        $db->columnValue = 1;
        $duplicate = $linker->bind(5, 'qq', 'QQ', 'openid-1', 'face.png');
        $this->assertSame('该QQ账号已被其他用户绑定', $duplicate['message']);
        $this->assertSame('state', $store->get('Oauth_state'));

        $state->persist('qq', 'state', 'bind', null);
        $db->columnValue = 0;
        $ok = $linker->bind(5, 'qq', 'QQ', 'openid-1', 'face.png');
        $this->assertSame('toast', $ok['action']);
        $this->assertSame('QQ账号绑定成功！', $ok['message']);
        $this->assertSame('user_center.php', $ok['redirect']);
        $this->assertNull($store->get('Oauth_state'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('SET qq_openid=:openid', (string) $execCalls[0][1]);
        $this->assertSame('openid-1', $execCalls[0][2][':openid']);
    }

    public function testAccountLinkerQuickRegisterCreatesUserAndReturnsPassword(): void
    {
        $db = new FakeConnection();
        $db->insertId = 123;
        $store = new ArraySessionStore();
        $state = new OAuthStateService($store, SYS_KEY);
        $state->persist('wx', 'state', null, 'quick_register');
        $linker = new OAuthAccountLinker(new UserAuthRepository($db), $store, ['title' => 'Demo'], 'hash', $state, SYS_KEY);

        $result = $linker->quickRegister('wx', 'openid-12345678', 'Alice', 'face.png');

        $this->assertSame('quick_register', $result['action']);
        $this->assertSame('wx_12345678', $result['username']);
        $this->assertIsString($result['password']);
        $this->assertSame(8, strlen($result['password']));
        $this->assertSame('注册成功 - Demo', $result['title']);
        $this->assertNull($store->get('Oauth_state'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('INSERT INTO kd_user', (string) $execCalls[0][1]);
        $this->assertTrue(password_verify($result['password'], (string) $execCalls[0][2][':password']));
        $this->assertSame('openid-12345678', $execCalls[0][2][':wx_openid']);
        $this->assertNull($execCalls[0][2][':qq_openid']);
    }

    public function testAccountLinkerQuickRegisterFailureClearsState(): void
    {
        $db = new FakeConnection();
        $db->execResult = false;
        $store = new ArraySessionStore();
        $state = new OAuthStateService($store, SYS_KEY);
        $state->persist('qq', 'state', null, 'quick_register');
        $linker = new OAuthAccountLinker(new UserAuthRepository($db), $store, [], 'hash', $state, SYS_KEY);

        $result = $linker->quickRegister('qq', 'openid-12345678', 'Alice', '');

        $this->assertSame('sysmsg', $result['action']);
        $this->assertSame('快速注册失败，请稍后重试', $result['message']);
        $this->assertNull($store->get('Oauth_state'));
    }

    public function testAccountLinkerAutoLoginExistingUserAndDisabledUser(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_user WHERE qq_openid=:openid'] = [
            'uid' => 42,
            'username' => 'alice',
            'password' => 'stored-hash',
            'enable' => 1,
        ];
        $store = new ArraySessionStore();
        $state = new OAuthStateService($store, SYS_KEY);
        $state->persist('qq', 'state', null, null);
        $linker = new OAuthAccountLinker(new UserAuthRepository($db), $store, [], 'hash', $state, SYS_KEY);

        $result = $linker->autoLogin('qq', 'openid-1', 'Alice', 'face.png');
        $this->assertSame('redirect', $result['action']);
        $this->assertSame('disk.php', $result['location']);
        $this->assertNull($store->get('Oauth_state'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('UPDATE kd_user SET loginip=:loginip', (string) $execCalls[0][1]);

        $disabledDb = new FakeConnection();
        $disabledDb->rows['FROM kd_user WHERE qq_openid=:openid'] = [
            'uid' => 42,
            'username' => 'alice',
            'password' => 'stored-hash',
            'enable' => 0,
        ];
        $disabledStore = new ArraySessionStore();
        $disabledState = new OAuthStateService($disabledStore, SYS_KEY);
        $disabledState->persist('qq', 'state', null, null);
        $disabledLinker = new OAuthAccountLinker(new UserAuthRepository($disabledDb), $disabledStore, [], 'hash', $disabledState, SYS_KEY);
        $disabled = $disabledLinker->autoLogin('qq', 'openid-1', 'Alice', 'face.png');
        $this->assertSame('sysmsg', $disabled['action']);
        $this->assertSame('当前用户已被禁止登录', $disabled['message']);
        $this->assertSame('state', $disabledStore->get('Oauth_state'));
    }
}
