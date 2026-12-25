<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\File\FileShareUpdate;
use RainbowDrive\File\FileShareService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Tests\Support\FakeConnection;

final class FileSharePolicyTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testDirectAndNormalShareAccessControl(): void
    {
        $file = FileRecord::fromRow([
            'id' => 100,
            'share_key' => 'abc12345',
            'direct_share_enabled' => 0,
            'normal_share_enabled' => 1,
            'share_expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);

        $this->assertTrue(FileSharePolicy::isAccessAllowed($file, true, 'direct'));
        $this->assertFalse(FileSharePolicy::isAccessAllowed($file, false, 'direct'));
        $this->assertTrue(FileSharePolicy::isAccessAllowed($file, false, 'normal'));

        FileSharePolicy::grantNormalAccess($file);
        $this->assertTrue(FileSharePolicy::isAccessAllowed($file, false, 'direct'));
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
        $this->assertStringContainsString('UPDATE pre_file SET share_key=:k', $execCalls[0][1]);
        $this->assertSame(1, $execCalls[0][2][':normal']);
        $info = $share->fileShareInfo($updated, 'https://example.com/');
        $this->assertStringContainsString('share.php?key=' . $updated->shareKey, (string) $info['share_link']);
        $this->assertFalse($info['share_expired']);
    }

    public function testExpiredShareDeniesNonOwner(): void
    {
        $expired = FileRecord::fromRow([
            'id' => 101,
            'share_key' => 'abc12345',
            'direct_share_enabled' => 1,
            'normal_share_enabled' => 1,
            'share_expires_at' => date('Y-m-d H:i:s', time() - 60),
        ]);

        $this->assertTrue(FileSharePolicy::isExpired($expired));
        $this->assertFalse(FileSharePolicy::isAccessAllowed($expired, false, 'direct'));
        $this->assertFalse(FileSharePolicy::isAccessAllowed($expired, false, 'normal'));
        $this->assertTrue(FileSharePolicy::isAccessAllowed($expired, true, 'direct'));
    }
}
