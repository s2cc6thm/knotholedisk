<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Core\SessionToken;
use RainbowDrive\Support\Security;

final class SessionTokenTest extends TestCase
{
    protected function setUp(): void
    {
        $_COOKIE = [];
    }

    private function expectedSignature(string $identity, string $passwordHash): string
    {
        $secret = hash('sha256', $passwordHash . "\t" . SYS_KEY);
        return hash_hmac('sha256', $identity, $secret);
    }

    public function testIdentityVerificationUsesHmacSha256(): void
    {
        $sig = $this->expectedSignature("alice\thash1", 'salt');
        $this->assertSame(64, strlen($sig));
        $this->assertTrue(SessionToken::verifyIdentity("alice\thash1", $sig, 'salt'));
        $this->assertFalse(SessionToken::verifyIdentity("alice\thash2", $sig, 'salt'));
        $this->assertFalse(SessionToken::verifyIdentity("alice\thash1", 'tampered', 'salt'));
    }

    public function testReadUserValidatesStructureAndExpiry(): void
    {
        $expire = time() + 3600;
        $sig = $this->expectedSignature("bob\tpass", 'salt');
        $_COOKIE['user_token'] = Security::authcode("9\t{$sig}\t{$expire}", 'ENCODE', SYS_KEY);

        $parsed = SessionToken::readUser();
        $this->assertIsArray($parsed);
        $this->assertSame(9, $parsed['uid']);
        $this->assertSame($sig, $parsed['signature']);

        $_COOKIE['user_token'] = Security::authcode("9\t{$sig}\t" . (time() - 10), 'ENCODE', SYS_KEY);
        $this->assertNull(SessionToken::readUser());
    }

    public function testReadAdminRejectsCorruptedCookie(): void
    {
        $_COOKIE['admin_token'] = 'corrupted-token';
        $this->assertNull(SessionToken::readAdmin());
    }

    public function testReadAdminParsesValidPayload(): void
    {
        $expire = time() + 3600;
        $sig = $this->expectedSignature("admin\tsecret", 'salt');
        $_COOKIE['admin_token'] = Security::authcode("admin\t{$sig}\t{$expire}", 'ENCODE', SYS_KEY);

        $parsed = SessionToken::readAdmin();
        $this->assertIsArray($parsed);
        $this->assertSame('admin', $parsed['user']);
        $this->assertSame($sig, $parsed['signature']);
    }
}
