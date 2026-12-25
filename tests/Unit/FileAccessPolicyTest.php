<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\Support\Security;
use RainbowDrive\Tests\Support\FakeConnection;

final class FileAccessPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        $_COOKIE = [];
        $_SESSION = [];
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

    public function testPasswordServiceHashesStoresAndVerifiesLegacyValues(): void
    {
        $hashed = FilePasswordService::hashForStorage('secret12');
        $this->assertIsString($hashed);
        $this->assertNotSame('secret12', $hashed);
        $this->assertTrue(password_verify('secret12', $hashed));
        $this->assertSame('', FilePasswordService::readablePassword($hashed));
        $this->assertSame('legacy-pwd', FilePasswordService::readablePassword('legacy-pwd'));
        $md5 = md5('legacy-password');
        $this->assertTrue(FilePasswordService::verify('legacy-password', $md5));
        $this->assertFalse(FilePasswordService::verify('wrong', $md5));
        $this->assertNull(FilePasswordService::hashForStorage('   '));
        $this->assertNull(FilePasswordService::prepareStored(''));
        $this->assertSame($hashed, FilePasswordService::prepareStored($hashed));
        $prepared = FilePasswordService::prepareStored('plain-password');
        $this->assertIsString($prepared);
        $this->assertTrue(password_verify('plain-password', $prepared));
        $this->expectException(InvalidArgumentException::class);
        FilePasswordService::hashForStorage('abc');
    }

    public function testPasswordServiceSingleAndBatchUpdatesUseSameHashingTrack(): void
    {
        $db = new FakeConnection();
        $db->affectedRows = 2;
        $service = new FilePasswordService($db);
        $this->assertTrue($service->updateSingle(FileRecord::fromRow(['id' => 4, 'uid' => 2, 'pwd' => '']), 'newpass1'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $single = $execCalls[0];
        $this->assertStringContainsString("lifecycle_status='active'", $single[1]);
        $this->assertTrue(password_verify('newpass1', $single[2][':pwd']));
        $this->assertSame(2, $service->updateBatch(2, [4, 5], 'newpass2'));
        $affectedCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'execAffected'));
        $batch = $affectedCalls[0];
        $this->assertStringContainsString("lifecycle_status='active'", $batch[1]);
        $this->assertStringContainsString('id IN (:id0,:id1)', $batch[1]);
        $this->assertTrue(password_verify('newpass2', $batch[2][':pwd']));
        $this->expectException(InvalidArgumentException::class);
        $service->updateSingle(FileRecord::fromRow(['id' => 4, 'uid' => 2, 'pwd' => password_hash('oldpass', PASSWORD_DEFAULT)]), 'newpass3', 'bad-old');
    }

    public function testGuestOwnsMatchesCookieToken(): void
    {
        $token = str_repeat('a', 32);
        $_COOKIE['guest_user_token'] = $token;
        $row = ['id' => 9, 'guest_token' => $token, 'addtime' => date('Y-m-d H:i:s')];
        $this->assertTrue(FileAccessPolicy::guestOwns(FileRecord::fromRow($row)));
        $this->assertTrue(FileAccessPolicy::guestOwnsRecent(FileRecord::fromRow($row)));
        $row['guest_token'] = str_repeat('b', 32);
        $this->assertFalse(FileAccessPolicy::guestOwns(FileRecord::fromRow($row)));
    }

    public function testGuestOwnsMatchesSignedGuestIdsAndSessionIds(): void
    {
        $_COOKIE['guest_token'] = Security::authcode((string) json_encode([5, 6]), 'ENCODE', SYS_KEY, 3600);
        $this->assertTrue(FileAccessPolicy::guestOwns(FileRecord::fromRow(['id' => 5, 'guest_token' => null])));
        $_SESSION['fileids'] = [7];
        $this->assertTrue(FileAccessPolicy::guestOwns(FileRecord::fromRow(['id' => 7])));
        $this->assertFalse(FileAccessPolicy::guestOwns(FileRecord::fromRow(['id' => 8])));
    }

    public function testGuestOwnsRecentRejectsOldGuestFiles(): void
    {
        $_SESSION['fileids'] = [11];
        $old = ['id' => 11, 'addtime' => date('Y-m-d H:i:s', strtotime('-8 days'))];
        $fresh = ['id' => 11, 'addtime' => date('Y-m-d H:i:s', strtotime('-1 day'))];
        $this->assertFalse(FileAccessPolicy::guestOwnsRecent(FileRecord::fromRow($old)));
        $this->assertTrue(FileAccessPolicy::guestOwnsRecent(FileRecord::fromRow($fresh)));
    }

    public function testOwnershipForLoggedInUserUsesOwnerUid(): void
    {
        $row = ['id' => 1, 'uid' => 42];
        $this->assertTrue(FileAccessPolicy::owns(FileRecord::fromRow($row), true, 42));
        $this->assertFalse(FileAccessPolicy::owns(FileRecord::fromRow($row), true, 43));
        $this->assertFalse(FileAccessPolicy::owns(FileRecord::fromRow($row), false, 42));
        $this->assertFalse(FileAccessPolicy::canClaimGuestFile(FileRecord::fromRow(['id' => 3, 'uid' => 0, 'guest_token' => null])));
    }
}
