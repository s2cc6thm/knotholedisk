<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\File\FileShareUpdate;
use KnotholeDisk\File\FileShareService;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Admin\FileAdminViewService;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\Tests\Support\FakeConnection;

final class FileSharePolicyTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testDirectAndNormalShareAccessControl(): void
    {
        $session = new ArraySessionStore();
        $file = FileRecord::fromRow([
            'id' => 100,
            'share_key' => 'abc12345',
            'direct_share_enabled' => 0,
            'normal_share_enabled' => 1,
            'share_expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);

        $this->assertTrue(FileSharePolicy::isAccessAllowed($file, true, 'direct', $session));
        $this->assertFalse(FileSharePolicy::isAccessAllowed($file, false, 'direct', $session));
        $this->assertTrue(FileSharePolicy::isAccessAllowed($file, false, 'normal', $session));

        FileSharePolicy::grantNormalAccess($file, $session);
        $this->assertTrue(FileSharePolicy::isAccessAllowed($file, false, 'direct', $session));
    }

    public function testShareServiceUpdatesAndFormatsShareState(): void
    {
        $db = new FakeConnection();
        $share = new FileShareService(new FolderRepository($db), new FileWriteRepository($db));
        $file = FileRecord::fromRow([
            'id' => 5,
            'uid' => 2,
            'share_key' => '',
            'share_expires_at' => null,
            'direct_share_enabled' => 0,
            'normal_share_enabled' => 0,
            'share_notice' => '',
        ]);
        $updated = $share->updateFileShare($file, FileShareUpdate::fromArray(['normal_share_enabled' => 1, 'share_notice' => 'hello', 'expiry' => '7d']));
        $this->assertSame(1, $updated->normalShareEnabled);
        $this->assertNotEmpty($updated->shareKey);
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertStringContainsString('UPDATE kd_file SET share_key=:k', $execCalls[0][1]);
        $this->assertSame(1, $execCalls[0][2][':normal']);
        $info = $share->fileShareInfo($updated, 'https://example.com/');
        $this->assertStringContainsString('share.php?key=' . $updated->shareKey, (string) $info['share_link']);
        $this->assertFalse($info['share_expired']);
    }

    public function testShareServiceClearsAndRecreatesKeyWhenNormalLinkToggled(): void
    {
        $db = new FakeConnection();
        $share = new FileShareService(new FolderRepository($db), new FileWriteRepository($db));
        $file = FileRecord::fromRow([
            'id' => 6,
            'uid' => 2,
            'share_key' => 'oldkey0000000001',
            'share_expires_at' => null,
            'direct_share_enabled' => 0,
            'normal_share_enabled' => 1,
            'share_notice' => '',
        ]);
        $disabled = $share->updateFileShare($file, FileShareUpdate::fromArray(['normal_share_enabled' => 0]));
        $this->assertSame(0, $disabled->normalShareEnabled);
        $this->assertNull($disabled->shareKey);
        $disabledInfo = $share->fileShareInfo($disabled, 'https://example.com/');
        $this->assertNull($disabledInfo['share_key']);
        $this->assertNull($disabledInfo['share_link']);

        $enabled = $share->updateFileShare($disabled, FileShareUpdate::fromArray(['normal_share_enabled' => 1, 'expiry' => 'permanent']));
        $this->assertSame(1, $enabled->normalShareEnabled);
        $this->assertNotEmpty($enabled->shareKey);
        $this->assertNotSame('oldkey0000000001', $enabled->shareKey);
        $enabledInfo = $share->fileShareInfo($enabled, 'https://example.com/');
        $this->assertStringContainsString('share.php?key=' . $enabled->shareKey, (string) $enabledInfo['share_link']);
    }

    public function testAdminViewDoesNotCreateOrExposeDisabledShareLinks(): void
    {
        $db = new FakeConnection();
        $hash = str_repeat('a', 32);
        $db->rows['hash=:hash'] = [
            'id' => 7,
            'uid' => 0,
            'name' => 'private.txt',
            'type' => 'txt',
            'size' => 12,
            'hash' => $hash,
            'share_key' => null,
            'direct_share_enabled' => 0,
            'normal_share_enabled' => 0,
            'share_expires_at' => null,
            'share_notice' => '',
            'share_count' => 0,
        ];
        $data = (new FileAdminViewService($db, []))->viewData($hash, 'https://example.com/');
        $this->assertNotNull($data);
        $this->assertSame('', $data['directLink']);
        $this->assertSame('', $data['pageLink']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertCount(0, $execCalls);
    }

    public function testExpiredShareDeniesNonOwner(): void
    {
        $session = new ArraySessionStore();
        $expired = FileRecord::fromRow([
            'id' => 101,
            'share_key' => 'abc12345',
            'direct_share_enabled' => 1,
            'normal_share_enabled' => 1,
            'share_expires_at' => date('Y-m-d H:i:s', time() - 60),
        ]);

        $this->assertTrue(FileSharePolicy::isExpired($expired));
        $this->assertFalse(FileSharePolicy::isAccessAllowed($expired, false, 'direct', $session));
        $this->assertFalse(FileSharePolicy::isAccessAllowed($expired, false, 'normal', $session));
        $this->assertTrue(FileSharePolicy::isAccessAllowed($expired, true, 'direct', $session));
    }
}
