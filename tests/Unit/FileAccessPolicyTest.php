<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\File\FileAccessPolicy;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\File\FilePasswordService;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Tests\Support\FakeConnection;

final class FileAccessPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        $_COOKIE = [];
        $_SESSION = [];
    }

    public function testVerifyPasswordHandlesOnlyHashedValues(): void
    {
        $hash = password_hash('secret-123', PASSWORD_DEFAULT);
        $this->assertTrue(FileAccessPolicy::verifyPassword('secret-123', $hash));
        $this->assertFalse(FileAccessPolicy::verifyPassword('wrong', $hash));
        $this->assertFalse(FileAccessPolicy::verifyPassword('legacy', 'legacy'));
        $this->assertFalse(FileAccessPolicy::verifyPassword('legacy', 'other'));
        $this->assertFalse(FileAccessPolicy::verifyPassword('secret-123', md5('secret-123')));
        $this->assertTrue(FileAccessPolicy::verifyPassword('anything', ''));
    }

    public function testPasswordServiceHashesStoresAndVerifiesHashes(): void
    {
        $hashed = FilePasswordService::hashForStorage('secret12');
        $this->assertIsString($hashed);
        $this->assertNotSame('secret12', $hashed);
        $this->assertTrue(password_verify('secret12', $hashed));
        $this->assertFalse(FilePasswordService::verify('secret12', 'secret12'));
        $md5 = md5('legacy-password');
        $this->assertFalse(FilePasswordService::verify('legacy-password', $md5));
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
        $session = new ArraySessionStore();
        $token = str_repeat('a', 32);
        $session->setCookie('guest_user_token', $token);
        $row = ['id' => 9, 'guest_token' => $token, 'addtime' => date('Y-m-d H:i:s')];
        $this->assertTrue(FileAccessPolicy::guestOwns(FileRecord::fromRow($row), $session, SYS_KEY));
        $this->assertTrue(FileAccessPolicy::guestOwnsRecent(FileRecord::fromRow($row), $session, SYS_KEY));
        $row['guest_token'] = str_repeat('b', 32);
        $this->assertFalse(FileAccessPolicy::guestOwns(FileRecord::fromRow($row), $session, SYS_KEY));
    }

    public function testGuestOwnsMatchesSignedGuestIdsAndSessionIds(): void
    {
        $session = new ArraySessionStore();
        $session->setCookie('guest_token', Security::encryptToken((string) json_encode([5, 6]), SYS_KEY, 3600));
        $this->assertTrue(FileAccessPolicy::guestOwns(FileRecord::fromRow(['id' => 5, 'guest_token' => null]), $session, SYS_KEY));
        $session->set('fileids', [7]);
        $this->assertTrue(FileAccessPolicy::guestOwns(FileRecord::fromRow(['id' => 7]), $session, SYS_KEY));
        $this->assertFalse(FileAccessPolicy::guestOwns(FileRecord::fromRow(['id' => 8]), $session, SYS_KEY));
    }

    public function testGuestOwnsRecentRejectsOldGuestFiles(): void
    {
        $session = new ArraySessionStore();
        $session->set('fileids', [11]);
        $old = ['id' => 11, 'addtime' => date('Y-m-d H:i:s', strtotime('-8 days'))];
        $fresh = ['id' => 11, 'addtime' => date('Y-m-d H:i:s', strtotime('-1 day'))];
        $this->assertFalse(FileAccessPolicy::guestOwnsRecent(FileRecord::fromRow($old), $session, SYS_KEY));
        $this->assertTrue(FileAccessPolicy::guestOwnsRecent(FileRecord::fromRow($fresh), $session, SYS_KEY));
    }

    public function testOwnershipForLoggedInUserUsesOwnerUid(): void
    {
        $row = ['id' => 1, 'uid' => 42];
        $session = new ArraySessionStore();
        $this->assertTrue(FileAccessPolicy::owns(FileRecord::fromRow($row), true, 42, $session, SYS_KEY));
        $this->assertFalse(FileAccessPolicy::owns(FileRecord::fromRow($row), true, 43, $session, SYS_KEY));
        $this->assertFalse(FileAccessPolicy::owns(FileRecord::fromRow($row), false, 42, $session, SYS_KEY));
        $this->assertFalse(FileAccessPolicy::canClaimGuestFile(FileRecord::fromRow(['id' => 3, 'uid' => 0, 'guest_token' => null]), $session, SYS_KEY));
    }

    public function testPasswordUnlockSessionBindsToCurrentPasswordDigest(): void
    {
        $session = new ArraySessionStore();
        $stored = password_hash('secret-123', PASSWORD_DEFAULT);
        $file = FileRecord::fromRow(['id' => 21, 'uid' => 3, 'pwd' => $stored]);
        $this->assertFalse(FileAccessPolicy::isPasswordUnlocked($file, $session));
        FileAccessPolicy::grantPasswordUnlock($file, $session);
        $this->assertTrue(FileAccessPolicy::isPasswordUnlocked($file, $session));
        $changed = FileRecord::fromRow(['id' => 21, 'uid' => 3, 'pwd' => password_hash('newpass', PASSWORD_DEFAULT)]);
        $this->assertFalse(FileAccessPolicy::isPasswordUnlocked($changed, $session));
        $other = FileRecord::fromRow(['id' => 22, 'uid' => 3, 'pwd' => $stored]);
        $this->assertFalse(FileAccessPolicy::isPasswordUnlocked($other, $session));
        $empty = FileRecord::fromRow(['id' => 23, 'uid' => 3, 'pwd' => '']);
        FileAccessPolicy::grantPasswordUnlock($empty, $session);
        $this->assertFalse(FileAccessPolicy::isPasswordUnlocked($empty, $session));
    }

    public function testFolderPasswordUnlockSessionBindsToStoredPassword(): void
    {
        $session = new ArraySessionStore();
        $this->assertFalse(FileAccessPolicy::isFolderPasswordUnlocked(9, 'folder-secret', $session));
        FileAccessPolicy::grantFolderPasswordUnlock(9, 'folder-secret', $session);
        $this->assertTrue(FileAccessPolicy::isFolderPasswordUnlocked(9, 'folder-secret', $session));
        $this->assertFalse(FileAccessPolicy::isFolderPasswordUnlocked(9, 'rotated-secret', $session));
        $this->assertFalse(FileAccessPolicy::isFolderPasswordUnlocked(10, 'folder-secret', $session));
        $this->assertFalse(FileAccessPolicy::isFolderPasswordUnlocked(9, '', $session));
        FileAccessPolicy::grantFolderPasswordUnlock(0, 'folder-secret', $session);
        $this->assertFalse(FileAccessPolicy::isFolderPasswordUnlocked(0, 'folder-secret', $session));
    }
}
