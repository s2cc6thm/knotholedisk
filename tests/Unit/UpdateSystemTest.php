<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;
use RainbowDrive\Update\DatabaseMigrator;
use RainbowDrive\Update\GitHubUpdateClient;
use RainbowDrive\Update\ManifestSigner;
use RainbowDrive\Update\PackageExtractor;
use RainbowDrive\Update\UpdateConfig;
use ZipArchive;

final class UpdateSystemTest extends TestCase
{
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeDir($dir);
        }
        $this->tempDirs = [];
    }

    public function testEd25519ManifestSignAndVerifyDetectsTampering(): void
    {
        $pair = ManifestSigner::generateKeyPair();
        $manifest = [
            'schema_version' => 1,
            'repo' => 's2cc6thm/knotholedisk',
            'version_name' => '1.0.1',
            'version_code' => 1002,
            'tag' => 'v1.0.1',
            'changelog' => "修复若干问题\n新增特性",
            'asset' => [
                'name' => 'knotholedisk-update-v1.0.1.zip',
                'size' => 123,
                'sha256' => str_repeat('a', 64),
                'download_url' => 'https://github.com/s2cc6thm/knotholedisk/releases/download/v1.0.1/knotholedisk-update-v1.0.1.zip',
            ],
            'download_mirrors' => ['https://gh-proxy.com/'],
        ];

        $signed = ManifestSigner::sign($manifest, $pair['private_key']);
        $reordered = array_reverse($signed, true);

        $error = null;
        self::assertTrue(ManifestSigner::verify($reordered, $pair['public_key'], $error));
        self::assertNull($error);

        $tampered = $signed;
        $tampered['asset']['sha256'] = str_repeat('b', 64);
        self::assertFalse(ManifestSigner::verify($tampered, $pair['public_key'], $error));
        self::assertSame('invalid_manifest_signature', $error);

        self::assertFalse(ManifestSigner::verify($signed, '', $error));
        self::assertSame('manifest_public_key_not_configured', $error);
    }

    public function testDownloadCandidatesRejectUnsafeUrlsAndKeepDirectFallbackLast(): void
    {
        $official = 'https://github.com/s2cc6thm/knotholedisk/releases/download/v1.0.1/knotholedisk-update-v1.0.1.zip';
        $candidates = UpdateConfig::buildDownloadCandidates(
            $official,
            [
                'https://mirror-a.example.com',
                'http://insecure.example.com/',
                'https://127.0.0.1/',
                'https://localhost/',
                'https://user:pass@evil.example.com/',
                'https://gh-proxy.com/',
            ],
            's2cc6thm/knotholedisk'
        );

        self::assertNotEmpty($candidates);
        self::assertSame('https://mirror-a.example.com/' . $official, $candidates[0]['url']);
        self::assertTrue($candidates[0]['via_mirror']);

        $last = $candidates[count($candidates) - 1];
        self::assertSame($official, $last['url']);
        self::assertFalse($last['via_mirror']);

        foreach ($candidates as $candidate) {
            self::assertStringNotContainsString('insecure.example.com', $candidate['url']);
            self::assertStringNotContainsString('127.0.0.1', $candidate['url']);
            self::assertStringNotContainsString('localhost', $candidate['url']);
            self::assertStringNotContainsString('evil.example.com', $candidate['url']);
        }

        self::assertSame([], UpdateConfig::buildDownloadCandidates('https://evil.com/x.zip', [], 's2cc6thm/knotholedisk'));
    }

    public function testNoticeFetchCacheStaleFallbackAndPopupRules(): void
    {
        $cacheDir = $this->makeTempDir('notice_cache');
        $calls = 0;

        $noticePayload = json_encode([
            'updated_at' => '2026-12-24T12:00:00+08:00',
            'notices' => [
                [
                    'id' => 'n1',
                    'title' => '1.0.0 开源发布',
                    'content' => "第一行\n第二行",
                    'url' => 'https://github.com/s2cc6thm/knotholedisk',
                ],
                [
                    'id' => 'n2',
                    'title' => '危险链接过滤',
                    'content' => '内容',
                    'url' => 'javascript:alert(1)',
                ],
            ],
            'popup' => [
                'enabled' => true,
                'id' => 'pop-1001',
                'title' => '版本提醒',
                'content' => '请升级至最新版',
                'url' => 'https://github.com/s2cc6thm/knotholedisk/releases',
                'url_text' => '查看发布',
                'max_version_code' => 1001,
                'expires_at' => '2099-01-01T00:00:00+00:00',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $client = new GitHubUpdateClient(
            $cacheDir,
            's2cc6thm/knotholedisk',
            'meta',
            '',
            static function (string $url, ?string &$err = null) use (&$calls, $noticePayload): string|false {
                $calls++;
                if ($calls === 1) {
                    $err = 'http_502';
                    return false;
                }
                return (string) $noticePayload;
            }
        );

        $first = $client->fetchNoticeBundle(false, 3600);
        self::assertTrue($first['ok']);
        self::assertFalse($first['cached']);
        self::assertSame(2, $calls);
        self::assertCount(2, $first['data']['notices']);
        self::assertSame('', $first['data']['notices'][1]['url']);

        $second = $client->fetchNoticeBundle(false, 3600);
        self::assertTrue($second['ok']);
        self::assertTrue($second['cached']);
        self::assertSame(2, $calls);

        $popupShow = $client->resolvePopupForVersion($first['data'], 1001, []);
        self::assertNotNull($popupShow);
        self::assertSame('pop-1001', $popupShow['id']);

        self::assertNull($client->resolvePopupForVersion($first['data'], 1002, []));
        self::assertNull($client->resolvePopupForVersion($first['data'], 1001, ['pop-1001']));

        $offlineClient = new GitHubUpdateClient(
            $cacheDir,
            's2cc6thm/knotholedisk',
            'meta',
            '',
            static function (string $url, ?string &$err = null): string|false {
                $err = 'timeout';
                return false;
            }
        );

        $stale = $offlineClient->fetchNoticeBundle(true, 3600);
        self::assertTrue($stale['ok']);
        self::assertTrue($stale['stale']);
        self::assertCount(2, $stale['data']['notices']);
    }

    public function testManifestVerificationAndMirrorFallbackOnCorruptedDownload(): void
    {
        $tmpDir = $this->makeTempDir('dl_test');
        $pair = ManifestSigner::generateKeyPair();

        $goodZipPath = $tmpDir . '/good.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($goodZipPath, ZipArchive::CREATE) === true);
        $zip->addFromString('index.php', '<?php echo "v1.0.1";');
        $zip->close();

        $goodBytes = (string) file_get_contents($goodZipPath);
        $goodHash = hash('sha256', $goodBytes);

        $manifest = ManifestSigner::sign([
            'schema_version' => 1,
            'repo' => 's2cc6thm/knotholedisk',
            'version_name' => '1.0.1',
            'version_code' => 1002,
            'tag' => 'v1.0.1',
            'changelog' => '优化体验',
            'release_url' => 'https://github.com/s2cc6thm/knotholedisk/releases/tag/v1.0.1',
            'asset' => [
                'name' => 'knotholedisk-update-v1.0.1.zip',
                'size' => strlen($goodBytes),
                'sha256' => $goodHash,
                'download_url' => 'https://github.com/s2cc6thm/knotholedisk/releases/download/v1.0.1/knotholedisk-update-v1.0.1.zip',
            ],
            'download_mirrors' => ['https://bad-mirror.example.com/'],
        ], $pair['private_key']);

        $downloadCalls = 0;
        $client = new GitHubUpdateClient(
            $tmpDir . '/cache',
            's2cc6thm/knotholedisk',
            'meta',
            $pair['public_key'],
            static fn (): string => json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            static function (string $url, string $savePath, ?string &$err = null) use (&$downloadCalls, $goodBytes): bool {
                $downloadCalls++;
                if (str_contains($url, 'bad-mirror.example.com')) {
                    file_put_contents($savePath, str_repeat('X', strlen($goodBytes)));
                    return true;
                }
                file_put_contents($savePath, $goodBytes);
                return true;
            }
        );

        $fetched = $client->fetchVerifiedManifest(true);
        self::assertTrue($fetched['ok']);

        $destZip = $tmpDir . '/downloaded.zip';
        $result = $client->downloadVerifiedPackage($fetched['data'], $destZip);
        self::assertTrue($result['ok']);
        self::assertSame(2, $downloadCalls);
        self::assertSame($goodHash, hash_file('sha256', $destZip));
    }

    public function testPackageExtractorProtectsSensitivePathsAndBlocksTraversal(): void
    {
        $tmpDir = $this->makeTempDir('extract_test');
        $destDir = $tmpDir . '/site';
        mkdir($destDir . '/install', 0775, true);
        file_put_contents($destDir . '/config.php', '<?php $db = "prod";');
        file_put_contents($destDir . '/install/install.lock', 'locked');

        $zipPath = $tmpDir . '/pkg.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE) === true);
        $zip->addFromString('config.php', '<?php $db = "overwritten";');
        $zip->addFromString('install/install.lock', 'hacked');
        $zip->addFromString('includes/new_feature.php', '<?php return true;');
        $zip->close();

        $extractor = new PackageExtractor();
        $err = null;
        $stats = $extractor->extract($zipPath, $destDir, $err);
        self::assertIsArray($stats);
        self::assertSame(1, $stats['extracted']);
        self::assertSame(2, $stats['skipped']);
        self::assertSame('<?php $db = "prod";', file_get_contents($destDir . '/config.php'));
        self::assertSame('locked', file_get_contents($destDir . '/install/install.lock'));
        self::assertSame('<?php return true;', file_get_contents($destDir . '/includes/new_feature.php'));

        $evilZipPath = $tmpDir . '/evil.zip';
        $evilZip = new ZipArchive();
        self::assertTrue($evilZip->open($evilZipPath, ZipArchive::CREATE) === true);
        $evilZip->addFromString('../outside.php', 'evil');
        $evilZip->close();

        $evilErr = null;
        self::assertFalse($extractor->extract($evilZipPath, $destDir, $evilErr));
        self::assertSame('zip_path_traversal', $evilErr);
    }

    public function testDatabaseMigratorRunsOrderedIdempotentAndResumesAfterFailure(): void
    {
        $tmpDir = $this->makeTempDir('migrate_test');
        $migrationsDir = $tmpDir . '/migrations';
        mkdir($migrationsDir, 0775, true);

        file_put_contents(
            $migrationsDir . '/0001_create_groups.php',
            <<<'PHP'
<?php
return static function ($db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS pre_user_groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
    $db->exec("INSERT OR IGNORE INTO pre_user_groups (id, name) VALUES (1, 'VIP')");
};
PHP
        );
        file_put_contents(
            $migrationsDir . '/0002_add_group_quota.php',
            <<<'PHP'
<?php
return static function ($db): void {
    $db->exec('ALTER TABLE pre_user_groups ADD COLUMN quota INTEGER NOT NULL DEFAULT 100');
};
PHP
        );

        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $migrator = new DatabaseMigrator($pdo, $migrationsDir);
        self::assertCount(2, $migrator->getPendingMigrations());

        $firstRun = $migrator->runPending();
        self::assertTrue($firstRun['ok']);
        self::assertSame(['0001_create_groups', '0002_add_group_quota'], $firstRun['executed']);
        self::assertSame([], $migrator->getPendingMigrations());

        $row = $pdo->query('SELECT name, quota FROM pre_user_groups WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('VIP', $row['name']);
        self::assertSame(100, (int) $row['quota']);

        $secondRun = $migrator->runPending();
        self::assertTrue($secondRun['ok']);
        self::assertSame([], $secondRun['executed']);
    }

    private function makeTempDir(string $prefix): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kd_' . $prefix . '_' . bin2hex(random_bytes(6));
        mkdir($dir, 0775, true);
        $this->tempDirs[] = $dir;
        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
