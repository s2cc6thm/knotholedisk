<?php

declare(strict_types=1);

/* 后台在线更新与数据库迁移编排服务，不直接读取 HTTP 超全局变量。 */

namespace RainbowDrive\Admin;

use Throwable;
use RainbowDrive\Core\Logger;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Update\DatabaseMigrator;
use RainbowDrive\Update\GitHubUpdateClient;
use RainbowDrive\Update\MarkdownRenderer;
use RainbowDrive\Update\PackageExtractor;
use RainbowDrive\Update\UpdateConfig;

final class UpdateAdminService
{
    private string $tempDir;
    private GitHubUpdateClient $client;
    private DatabaseMigrator $migrator;

    public function __construct(
        private ConnectionInterface $db
    ) {
        $this->tempDir = rtrim(ROOT, '/\\') . '/storage/cache/';
        if (!is_dir($this->tempDir)) {
            @mkdir($this->tempDir, 0775, true);
        }
        $this->client = new GitHubUpdateClient($this->tempDir);
        $this->migrator = new DatabaseMigrator($db, ROOT . 'database/migrations');
    }

    public function isZipAvailable(): bool
    {
        return class_exists('ZipArchive');
    }

    /**
     * @return array<string, mixed>
     */
    public function pageData(bool $forceRefresh): array
    {
        $manifestResult = $this->client->fetchVerifiedManifest($forceRefresh);
        $info = $manifestResult['ok'] && is_array($manifestResult['data'] ?? null) ? $manifestResult['data'] : null;
        $errorText = !$manifestResult['ok'] ? GitHubUpdateClient::errorLabel((string) ($manifestResult['error'] ?? 'manifest_fetch_failed')) : null;
        $remoteCode = $info ? (int) ($info['version_code'] ?? 0) : 0;
        $remoteName = $info ? (string) ($info['version_name'] ?? '') : '';
        $hasUpdate = $info !== null && $remoteCode > VERSION_CODE;
        $changelog = $info ? trim((string) ($info['changelog'] ?? '')) : '';
        $releaseUrl = $info ? trim((string) ($info['release_url'] ?? '')) : '';
        $pendingMigrations = [];
        $migrationCheckError = null;
        try {
            $pendingMigrations = $this->migrator->getPendingMigrations();
        } catch (Throwable $e) {
            Logger::error('Pending migration check failed: ' . $e->getMessage());
            $migrationCheckError = '检测数据库版本失败，请稍后重试';
        }
        return [
            'errorText' => $errorText,
            'hasUpdate' => $hasUpdate,
            'remoteCode' => $remoteCode,
            'remoteName' => $remoteName,
            'releaseUrl' => $releaseUrl,
            'currentVersion' => (string) APP_VERSION,
            'currentVersionCode' => (int) VERSION_CODE,
            'changelogHtml' => $changelog !== '' ? MarkdownRenderer::render($changelog) : '',
            'hasChangelog' => $changelog !== '',
            'pendingMigrations' => $pendingMigrations,
            'migrationCheckError' => $migrationCheckError,
            'githubReleasesUrl' => 'https://github.com/' . UpdateConfig::repo() . '/releases',
        ];
    }

    public function runMigrations(
        string $expectedCsrf,
        callable $emit,
        bool $isPost = true,
        ?string $submittedCsrf = null
    ): void {
        if (!$this->validateCsrf($expectedCsrf, $isPost, $submittedCsrf)) {
            $emit('error', '请求已失效，请返回重试。');
            return;
        }
        $result = $this->executePendingMigrations($this->migrator, $emit, false);
        if ($result['ok']) {
            $emit('success', '全部数据库更新执行完成，数据库版本：' . ((string) ($result['version'] ?? DB_VERSION)) . '。');
        } else {
            $emit('warning', '数据库更新已中断，版本号未变更，请排查错误后重新执行：' . (string) ($result['error'] ?? '未知错误'));
        }
    }

    public function runUpdate(
        string $expectedCsrf,
        callable $emit,
        bool $isPost = true,
        ?string $submittedCsrf = null
    ): void {
        if (!$this->validateCsrf($expectedCsrf, $isPost, $submittedCsrf)) {
            $emit('error', '请求已失效，请返回系统更新页面重试。');
            return;
        }
        $manifest = $this->fetchAndValidateTargetManifest($emit);
        if ($manifest === null) {
            return;
        }

        $remoteCode = (int) ($manifest['version_code'] ?? 0);
        $remoteName = (string) ($manifest['version_name'] ?? '');
        $localZip = $this->downloadPackage($manifest, $remoteCode, $emit);
        if ($localZip === null) {
            return;
        }

        $extractor = new PackageExtractor();
        $deployed = $this->extractAndDeployPackage($extractor, $localZip, $remoteCode, $emit);
        if ($deployed === null) {
            return;
        }

        $freshMigrator = new DatabaseMigrator($this->db, ROOT . 'database/migrations');
        $migrationResult = $this->executePendingMigrations($freshMigrator, $emit, true);
        if ((bool) $migrationResult['ok']) {
            $extractor->removeDirectory($deployed['workDir']);
            $emit('success', '系统更新完成！当前版本：v' . $remoteName . '（#' . $remoteCode . '）');
            return;
        }

        $extractor->rollback($deployed['files'], ROOT, $deployed['backupDir']);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $extractor->removeDirectory($deployed['workDir']);
        $emit('error', '数据库更新失败：' . (string) ($migrationResult['error'] ?? '未知错误'));
        $emit('warning', '程序文件已回滚到更新前版本，版本号保持不变，请排查后重试更新。');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchAndValidateTargetManifest(callable $emit): ?array
    {
        $emit('info', '正在获取并验证签名更新清单…');
        $manifestResult = $this->client->fetchVerifiedManifest(true);
        if (!$manifestResult['ok'] || !is_array($manifestResult['data'] ?? null)) {
            $emit('error', '获取更新清单失败：' . GitHubUpdateClient::errorLabel((string) ($manifestResult['error'] ?? 'unknown')));
            return null;
        }
        $manifest = $manifestResult['data'];
        $remoteCode = (int) ($manifest['version_code'] ?? 0);
        $remoteName = (string) ($manifest['version_name'] ?? '');
        $minPhp = trim((string) ($manifest['min_php'] ?? ''));
        if ($remoteCode <= VERSION_CODE) {
            $emit('success', '当前已是最新版本（v' . APP_VERSION . '），无需更新。');
            return null;
        }
        if ($minPhp !== '' && version_compare(PHP_VERSION, $minPhp, '<')) {
            $emit('error', '新版本需要 PHP ' . $minPhp . ' 及以上，当前 PHP 版本为 ' . PHP_VERSION . '。');
            return null;
        }
        $emit('success', '数字签名校验通过，准备从 v' . APP_VERSION . '（#' . VERSION_CODE . '）升级到 v' . $remoteName . '（#' . $remoteCode . '）。');
        return $manifest;
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function downloadPackage(array $manifest, int $remoteCode, callable $emit): ?string
    {
        $localZip = $this->tempDir . 'update_' . $remoteCode . '.zip';
        $downloadResult = $this->client->downloadVerifiedPackage(
            $manifest,
            $localZip,
            static function (int $attempt, int $total, bool $viaMirror) use ($emit): void {
                if ($attempt === 1) {
                    $emit('info', '正在下载更新包并校验完整性…');
                } elseif (!$viaMirror) {
                    $emit('info', '正在切换官方直连线路下载更新包…');
                } else {
                    $emit('info', '当前下载节点不可用，正在自动切换备用线路（' . $attempt . '/' . $total . '）…');
                }
            }
        );
        if (!$downloadResult['ok']) {
            @unlink($localZip);
            $emit('error', '下载或校验更新包失败：' . GitHubUpdateClient::errorLabel((string) ($downloadResult['error'] ?? 'download_failed')));
            return null;
        }
        $emit('success', '更新包下载完成，SHA256 完整性校验通过。');
        return $localZip;
    }

    /**
     * @return array{workDir: string, backupDir: string, files: list<string>}|null
     */
    private function extractAndDeployPackage(PackageExtractor $extractor, string $localZip, int $remoteCode, callable $emit): ?array
    {
        $workDir = $this->tempDir . 'update_' . $remoteCode . '_' . bin2hex(random_bytes(6));
        $stagingDir = $workDir . '/stage';
        $backupDir = $workDir . '/backup';
        if (!@mkdir($stagingDir, 0775, true) || !@mkdir($backupDir, 0775, true)) {
            @unlink($localZip);
            $emit('error', '创建更新临时目录失败，请检查 storage/cache 目录写入权限。');
            return null;
        }

        $emit('info', '正在解压更新包到临时目录（自动保护配置文件与上传数据）…');
        $extractError = null;
        $extractResult = $extractor->extract($localZip, $stagingDir, $extractError);
        @unlink($localZip);
        if ($extractResult === false) {
            $extractor->removeDirectory($workDir);
            $emit('error', '解压更新包失败，网站文件未改动：' . (string) ($extractError ?? 'extract_failed'));
            return null;
        }

        $emit('info', '正在备份并替换程序文件…');
        $deployError = null;
        $deployResult = $extractor->deploy($stagingDir, ROOT, $backupDir, $deployError);
        if ($deployResult === false) {
            $extractor->removeDirectory($workDir);
            $emit('error', '替换程序文件失败，已回滚到更新前状态：' . (string) ($deployError ?? 'deploy_failed'));
            return null;
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $emit('success', '程序文件已替换（写入 ' . (int) ($deployResult['deployed'] ?? 0) . ' 个文件，跳过 ' . (int) ($extractResult['skipped'] ?? 0) . ' 个受保护路径）。');

        return [
            'workDir' => $workDir,
            'backupDir' => $backupDir,
            'files' => is_array($deployResult['files'] ?? null) ? array_values($deployResult['files']) : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function executePendingMigrations(DatabaseMigrator $migrator, callable $emit, bool $afterDeploy): array
    {
        try {
            $pending = $migrator->getPendingMigrations();
            if ($pending === []) {
                $emit('info', $afterDeploy ? '本次更新无需变更数据库结构，正在校对数据库版本…' : '没有待执行的数据库迁移，正在校对数据库版本…');
            } else {
                $emit('info', '检测到 ' . count($pending) . ' 项待执行的数据库更新，正在依次执行…');
            }
            return $migrator->upgrade(static function (string $stage, string $version, ?string $error) use ($emit): void {
                if ($stage === 'running') {
                    $emit('info', '正在执行数据库更新：' . $version);
                } elseif ($stage === 'done') {
                    $emit('success', '已完成数据库更新：' . $version);
                } elseif ($stage === 'error') {
                    $emit('error', '数据库更新失败（' . $version . '）：' . ($error ?? '未知错误'));
                }
            }, (string) DB_VERSION);
        } catch (Throwable $e) {
            Logger::error('Database update failed: ' . $e->getMessage());
            return ['ok' => false, 'executed' => [], 'failed' => null, 'error' => '数据库更新失败，请稍后重试'];
        }
    }

    private function validateCsrf(string $expected, bool $isPost, ?string $submittedCsrf): bool
    {
        if (!$isPost || $submittedCsrf === null || $submittedCsrf === '') {
            return false;
        }
        return hash_equals($expected, $submittedCsrf);
    }
}
