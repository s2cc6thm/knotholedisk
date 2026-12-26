<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Api\ApiAuthService;
use KnotholeDisk\Api\ApiInput;
use KnotholeDisk\Api\Auth\ApiRegistrationService;
use KnotholeDisk\Api\Auth\ApiTokenService;
use KnotholeDisk\Api\CloudApiException;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\AuthContext;
use KnotholeDisk\Security\LoginRateLimiter;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Tests\Support\FakeConnection;

final class ApiAuthSplitTest extends TestCase
{
    protected function setUp(): void
    {
        AuthContext::setCurrent(new AuthContext());
        LoginRateLimiter::reset('user', '192.0.2.44', 10, 900);
    }

    protected function tearDown(): void
    {
        AuthContext::setCurrent(new AuthContext());
    }

    public function testTokenServiceIssuesDecodableBearerToken(): void
    {
        $db = new FakeConnection();
        $service = new ApiTokenService($db, ['syskey' => 'salt'], SYS_KEY);
        $user = ['uid' => 9, 'username' => 'alice', 'password' => 'stored-pass', 'enable' => 1];

        $issued = $service->issue($user);

        $this->assertSame(2592000, $issued['expires_in']);
        $this->assertGreaterThan(time() + 2591990, $issued['expires_at']);
        $decoded = Security::decryptToken($issued['token'], SYS_KEY);
        $parts = explode("\t", $decoded);
        $this->assertCount(3, $parts);
        $this->assertSame('9', $parts[0]);
        $this->assertSame(hash_hmac('sha256', "alice\tstored-pass", 'salt'), $parts[1]);
        $this->assertSame((string) $issued['expires_at'], $parts[2]);
    }

    public function testTokenServiceAuthenticatesValidTokenAndRejectsInvalidHeaders(): void
    {
        $db = new FakeConnection();
        $row = [
            'uid' => 9,
            'username' => 'alice',
            'password' => 'stored-pass',
            'enable' => 1,
        ];
        $db->rows['FROM kd_user WHERE uid=:uid'] = $row;
        $service = new ApiTokenService($db, ['syskey' => 'unit-test-sys-key'], SYS_KEY);
        $token = $service->issue($row)['token'];

        $auth = new ApiAuthService($db, ['syskey' => SYS_KEY], '127.0.0.1');
        $user = $auth->authenticate('Bearer ' . $token);
        $this->assertSame(9, intval($user['uid']));
        $this->assertTrue(AuthContext::current()->isUser());
        $this->assertSame(9, AuthContext::current()->userId());

        $this->assertApiError(
            fn () => $service->authenticate(null),
            '缺少 Authorization: Bearer 令牌',
            ApiCode::UNAUTHORIZED->value
        );
        $this->assertApiError(
            fn () => $service->authenticate('Basic abc'),
            '缺少 Authorization: Bearer 令牌',
            ApiCode::UNAUTHORIZED->value
        );
        $this->assertApiError(
            fn () => $service->authenticate('Bearer    '),
            '缺少 Authorization: Bearer 令牌',
            ApiCode::UNAUTHORIZED->value
        );
        $this->assertApiError(
            fn () => $service->authenticate('Bearer broken-token'),
            'Token 无效或已过期，请重新登录',
            ApiCode::UNAUTHORIZED->value
        );
    }

    public function testTokenServiceRejectsExpiredMismatchedAndDisabledAccounts(): void
    {
        $db = new FakeConnection();
        $row = [
            'uid' => 9,
            'username' => 'alice',
            'password' => 'stored-pass',
            'enable' => 1,
        ];
        $db->rows['FROM kd_user WHERE uid=:uid'] = $row;
        $service = new ApiTokenService($db, ['syskey' => 'salt'], SYS_KEY);

        $expired = Security::encryptToken("9\t" . hash_hmac('sha256', "alice\tstored-pass", 'salt') . "\t" . (time() - 10), SYS_KEY);
        $this->assertApiError(
            fn () => $service->authenticate('Bearer ' . $expired),
            'Token 无效或已过期，请重新登录',
            ApiCode::UNAUTHORIZED->value
        );

        $badSig = Security::encryptToken("9\twrong-sid\t" . (time() + 600), SYS_KEY);
        $this->assertApiError(
            fn () => $service->authenticate('Bearer ' . $badSig),
            'Token 无效或已过期，请重新登录',
            ApiCode::UNAUTHORIZED->value
        );

        $disabledDb = new FakeConnection();
        $disabledDb->rows['FROM kd_user WHERE uid=:uid'] = [
            'uid' => 9,
            'username' => 'alice',
            'password' => 'stored-pass',
            'enable' => 0,
        ];
        $disabledService = new ApiTokenService($disabledDb, ['syskey' => 'salt'], SYS_KEY);
        $token = $disabledService->issue($row)['token'];
        $this->assertApiError(
            fn () => $disabledService->authenticate('Bearer ' . $token),
            '账号已被禁用',
            ApiCode::NO_ACTION->value
        );
    }

    public function testRegistrationSendCodeValidationAndDisabledMail(): void
    {
        $db = new FakeConnection();
        $tokens = new ApiTokenService($db, [], 'unit-test-sys-key');
        $closed = new ApiRegistrationService($db, [], '127.0.0.1', $tokens);
        $this->assertApiError(
            fn () => $closed->registerSendCode(ApiInput::fromArray(['email' => 'user@example.com'])),
            '未开启用户系统',
            ApiCode::ERROR->value
        );

        $service = new ApiRegistrationService($db, ['userlogin' => '1'], '127.0.0.1', $tokens);
        $this->assertApiError(
            fn () => $service->registerSendCode(ApiInput::fromArray(['email' => 'bad-email'])),
            '邮箱格式不正确',
            ApiCode::INVALID_PARAM->value
        );
        $this->assertApiError(
            fn () => $service->registerSendCode(ApiInput::fromArray(['email' => 'user@example.com'])),
            '邮件服务未启用',
            ApiCode::ERROR->value
        );
    }

    public function testRegistrationValidatesUserFieldsAndDuplicateUsername(): void
    {
        $db = new FakeConnection();
        $service = new ApiRegistrationService($db, ['userlogin' => '1'], '127.0.0.1', new ApiTokenService($db, [], 'unit-test-sys-key'));

        $this->assertApiError(
            fn () => $service->registerUser(ApiInput::fromArray(['username' => '', 'password' => 'secret1'])),
            '用户名不能为空',
            ApiCode::INVALID_PARAM->value
        );
        $this->assertApiError(
            fn () => $service->registerUser(ApiInput::fromArray(['username' => 'ab', 'password' => 'secret1'])),
            '用户名必须为 4-20 位字母、数字或下划线',
            ApiCode::INVALID_PARAM->value
        );
        $this->assertApiError(
            fn () => $service->registerUser(ApiInput::fromArray(['username' => 'alice', 'password' => ''])),
            '密码不能为空',
            ApiCode::INVALID_PARAM->value
        );
        $this->assertApiError(
            fn () => $service->registerUser(ApiInput::fromArray(['username' => 'alice', 'password' => '123'])),
            '密码长度需在 6-64 位之间',
            ApiCode::INVALID_PARAM->value
        );
        $this->assertApiError(
            fn () => $service->registerUser(ApiInput::fromArray([
                'username' => 'alice',
                'password' => 'secret1',
                'nickname' => str_repeat('长', 21),
            ])),
            '昵称不能超过 20 个字符',
            ApiCode::INVALID_PARAM->value
        );

        $db->columnValue = 1;
        $this->assertApiError(
            fn () => $service->registerUser(ApiInput::fromArray([
                'username' => 'alice',
                'password' => 'secret1',
            ])),
            '用户名已存在',
            ApiCode::ERROR->value
        );
    }

    public function testRegistrationCreatesUserAndReturnsIssuedToken(): void
    {
        $db = new FakeConnection();
        $db->columnValue = 0;
        $db->insertId = 202;
        $db->rows['FROM kd_user WHERE uid=:uid'] = [
            'uid' => 202,
            'username' => 'alice',
            'password' => 'stored-pass',
            'enable' => 1,
        ];
        $conf = ['userlogin' => '1', 'syskey' => 'salt'];
        $service = new ApiRegistrationService($db, $conf, '127.0.0.1', new ApiTokenService($db, $conf, 'unit-test-sys-key'));

        $result = $service->registerUser(ApiInput::fromArray([
            'username' => 'alice',
            'password' => 'secret1',
            'nickname' => 'Alice',
            'email' => '',
        ]));

        $this->assertSame(202, $result['uid']);
        $this->assertSame('alice', $result['username']);
        $this->assertSame('Alice', $result['nickname']);
        $this->assertSame(2592000, $result['expires_in']);
        $this->assertIsString($result['token']);
        $decoded = Security::decryptToken($result['token'], 'unit-test-sys-key');
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringStartsWith("202\t", $decoded);
        $this->assertStringContainsString(hash_hmac('sha256', "alice\tstored-pass", 'salt'), $decoded);
        $this->assertStringContainsString('INSERT INTO kd_user', (string) $execCalls[0][1]);
        $this->assertTrue(password_verify('secret1', (string) $execCalls[0][2][':password']));
    }

    public function testRegistrationFailureAndMainLoginPath(): void
    {
        $failDb = new FakeConnection();
        $failDb->columnValue = 0;
        $failDb->execResult = false;
        $service = new ApiRegistrationService($failDb, ['userlogin' => '1'], '127.0.0.1', new ApiTokenService($failDb, [], 'unit-test-sys-key'));
        $this->assertApiError(
            fn () => $service->registerUser(ApiInput::fromArray(['username' => 'alice', 'password' => 'secret1'])),
            '注册失败，请稍后重试',
            ApiCode::INTERNAL_ERROR->value
        );

        $loginDb = new FakeConnection();
        $loginDb->rows['FROM kd_user WHERE username=:username'] = [
            'uid' => 7,
            'username' => 'alice',
            'password' => password_hash('secret1', PASSWORD_DEFAULT),
            'nickname' => 'Alice',
            'email' => 'alice@example.com',
            'level' => 1,
            'enable' => 1,
        ];
        $auth = new ApiAuthService($loginDb, ['userlogin' => '1', 'syskey' => 'salt'], '192.0.2.44');
        $result = $auth->loginUser(ApiInput::fromArray(['username' => 'alice', 'password' => 'secret1']));
        $this->assertSame(7, $result['user']['uid']);
        $this->assertSame('alice', $result['user']['username']);
        $this->assertSame(2592000, $result['expires_in']);
        $this->assertNotSame('', $result['token']);
    }

    private function assertApiError(callable $action, string $message, int $code): void
    {
        try {
            $action();
            $this->fail('Expected CloudApiException: ' . $message);
        } catch (CloudApiException $e) {
            $this->assertSame($message, $e->getMessage());
            $this->assertSame($code, $e->getCode());
        }
    }
}
