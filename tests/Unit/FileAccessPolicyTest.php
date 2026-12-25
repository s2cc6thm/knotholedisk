<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\File\FileAccessPolicy;

final class FileAccessPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        $_COOKIE = [];
        $_SESSION = [];
        $GLOBALS['__test_guest_file_ids'] = [];
    }

    public function testVerifyPasswordHandlesPlainAndHashedValues(): void
    {
        $hash = password_hash('secret-123', PASSWORD_DEFAULT);
        $this->assertTrue(FileAccessPolicy::verifyPassword('secret-123', $hash));
        $this->assertFalse(FileAccessPolicy::verifyPassword('wrong', $hash));
        $this->assertTrue(FileAccessPolicy::verifyPassword('legacy', 'legacy'));
        $this->assertFalse(FileAccessPolicy::verifyPassword('legacy', 'other'));
        $this->assertTrue(FileAccessPolicy::verifyPassword('anything', ''));
    }

    public function testGuestOwnsMatchesCookieToken(): void
    {
        $token = str_repeat('a', 32);
        $_COOKIE['guest_user_token'] = $token;
        $row = ['id' => 9, 'guest_token' => $token, 'addtime' => date('Y-m-d H:i:s')];
        $this->assertTrue(FileAccessPolicy::guestOwns($row));
        $this->assertTrue(FileAccessPolicy::guestOwnsRecent($row));
        $row['guest_token'] = str_repeat('b', 32);
        $this->assertFalse(FileAccessPolicy::guestOwns($row));
    }

    public function testGuestOwnsMatchesLegacyIdsAndSessionIds(): void
    {
        $GLOBALS['__test_guest_file_ids'] = [5, 6];
        $this->assertTrue(FileAccessPolicy::guestOwns(['id' => 5, 'guest_token' => null]));
        $_SESSION['fileids'] = [7];
        $this->assertTrue(FileAccessPolicy::guestOwns(['id' => 7]));
        $this->assertFalse(FileAccessPolicy::guestOwns(['id' => 8]));
    }

    public function testGuestOwnsRecentRejectsOldGuestFiles(): void
    {
        $_SESSION['fileids'] = [11];
        $old = ['id' => 11, 'addtime' => date('Y-m-d H:i:s', strtotime('-8 days'))];
        $fresh = ['id' => 11, 'addtime' => date('Y-m-d H:i:s', strtotime('-1 day'))];
        $this->assertFalse(FileAccessPolicy::guestOwnsRecent($old));
        $this->assertTrue(FileAccessPolicy::guestOwnsRecent($fresh));
    }

    public function testOwnershipForLoggedInUserUsesOwnerUid(): void
    {
        $row = ['id' => 1, 'uid' => 42];
        $this->assertTrue(FileAccessPolicy::owns($row, true, 42));
        $this->assertFalse(FileAccessPolicy::owns($row, true, 43));
        $this->assertFalse(FileAccessPolicy::owns($row, false, 42));
        $this->assertTrue(FileAccessPolicy::canClaimGuestFile(['id' => 3, 'uid' => 0, 'guest_token' => null]) === false);
    }
}
