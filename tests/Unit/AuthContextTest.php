<?php

declare(strict_types=1);

/* AuthContext 单元测试：验证 Token 签名、自动解封、无超全局 SessionStore 注入与 UnauthenticatedException。 */

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Core\ArraySessionStore;
use RainbowDrive\Core\AuthContext;
use RainbowDrive\Core\UnauthenticatedException;
use RainbowDrive\Support\Security;
use RainbowDrive\Tests\Support\FakeConnection;

final class AuthContextTest extends TestCase
{
    protected function setUp(): void
    {
        $_COOKIE = [];
        $_SESSION = [];
    }

    /**
     * @param array<string, mixed>|null $userRow
     */
    private function fakeDb(?array $userRow): FakeConnection
    {
        $db = new FakeConnection();
        if ($userRow !== null) {
            $db->rows['FROM pre_user'] = $userRow;
        }
        return $db;
    }

    private function userToken(int $uid, string $username, string $password, string $passwordHash, int $expire): string
    {
        $secret = hash('sha256', $passwordHash . "\t" . SYS_KEY);
        $signature = hash_hmac('sha256', $username . "\t" . $password, $secret);
        return Security::authcode($uid . "\t" . $signature . "\t" . $expire, 'ENCODE', SYS_KEY);
    }

    public function testInvalidSignatureDoesNotLeakUserIdOrRow(): void
    {
        $row = [
            'uid' => 42,
            'username' => 'alice',
            'password' => 'hashed-pass',
            'enable' => 1,
            'ban_until' => null,
        ];
        $db = $this->fakeDb($row);
        $_COOKIE['user_token'] = Security::authcode("42\twrong-sid\t" . (time() + 3600), 'ENCODE', SYS_KEY);

        $ctx = AuthContext::detect($db, [], 'salt', new ArraySessionStore());

        $this->assertFalse($ctx->isUser());
        $this->assertTrue($ctx->isGuest());
        $this->assertSame(0, $ctx->userId());
        $this->assertNull($ctx->userRow());
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertCount(0, $execCalls);
    }

    public function testExpiredUserTokenIsRejected(): void
    {
        $row = [
            'uid' => 42,
            'username' => 'alice',
            'password' => 'hashed-pass',
            'enable' => 1,
            'ban_until' => null,
        ];
        $_COOKIE['user_token'] = $this->userToken(42, 'alice', 'hashed-pass', 'salt', time() - 60);

        $ctx = AuthContext::detect($this->fakeDb($row), [], 'salt', new ArraySessionStore());

        $this->assertFalse($ctx->isUser());
        $this->assertSame(0, $ctx->userId());
        $this->assertNull($ctx->userRow());
    }

    public function testValidTokenAutoUnbansExpiredSuspension(): void
    {
        $row = [
            'uid' => 42,
            'username' => 'alice',
            'password' => 'hashed-pass',
            'enable' => 0,
            'ban_until' => date('Y-m-d H:i:s', time() - 120),
        ];
        $db = $this->fakeDb($row);
        $_COOKIE['user_token'] = $this->userToken(42, 'alice', 'hashed-pass', 'salt', time() + 3600);

        $ctx = AuthContext::detect($db, [], 'salt', new ArraySessionStore());

        $this->assertTrue($ctx->isUser());
        $this->assertSame(42, $ctx->userId());
        $this->assertNotNull($ctx->userRow());
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertCount(1, $execCalls);
        $this->assertStringContainsString('SET enable=1, ban_until=NULL', $execCalls[0][1]);
    }

    public function testDisabledUserMarksSessionStoreWithoutSuperglobal(): void
    {
        $row = [
            'uid' => 42,
            'username' => 'alice',
            'password' => 'hashed-pass',
            'enable' => 0,
            'ban_until' => null,
        ];
        $session = new ArraySessionStore();
        $_COOKIE['user_token'] = $this->userToken(42, 'alice', 'hashed-pass', 'salt', time() + 3600);

        $ctx = AuthContext::detect($this->fakeDb($row), [], 'salt', $session);

        $this->assertFalse($ctx->isUser());
        $this->assertTrue($session->get('user_block'));
    }

    public function testRequireGuardsThrowUnauthenticatedExceptionInsteadOfExiting(): void
    {
        $guest = new AuthContext();

        try {
            $guest->requireAdmin('/admin/login.php');
            $this->fail('Expected UnauthenticatedException');
        } catch (UnauthenticatedException $e) {
            $this->assertSame('/admin/login.php', $e->loginUrl());
            $this->assertSame(401, $e->httpStatus());
        }

        $this->expectException(UnauthenticatedException::class);
        $guest->requireUser('/user/login.php');
    }

    public function testAdminTokenRequiresMatchingIdentityAndSignature(): void
    {
        $conf = ['admin_user' => 'admin', 'admin_pwd' => 'stored-admin-hash'];
        $secret = hash('sha256', 'salt' . "\t" . SYS_KEY);
        $signature = hash_hmac('sha256', "admin\tstored-admin-hash", $secret);
        $_COOKIE['admin_token'] = Security::authcode("admin\t{$signature}\t" . (time() + 3600), 'ENCODE', SYS_KEY);

        $ctx = AuthContext::detect($this->fakeDb(null), $conf, 'salt', new ArraySessionStore());

        $this->assertTrue($ctx->isAdmin());
        $this->assertSame('admin', $ctx->adminUser());
    }
}
