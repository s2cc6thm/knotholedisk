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
