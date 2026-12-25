<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

final class GitHubUpdateClient
{
    private string $cacheDir;
    private string $repo;
    private string $noticeBranch;
    private string $publicKey;
    private $httpGet;
    private $httpDownload;

    public function __construct(
        string $cacheDir,
        ?string $repo = null,
        ?string $noticeBranch = null,
        ?string $publicKey = null,
        ?callable $httpGet = null,
        ?callable $httpDownload = null
    ) {
        $this->cacheDir = rtrim($cacheDir, '/\\');
        $this->repo = $repo ?? UpdateConfig::repo();
        $this->noticeBranch = $noticeBranch ?? UpdateConfig::noticeBranch();
        $this->publicKey = $publicKey ?? UpdateConfig::manifestPublicKey();
        $this->httpGet = $httpGet ?? [$this, 'curlGet'];
        $this->httpDownload = $httpDownload ?? [$this, 'curlDownload'];
    }

    public function fetchNoticeBundle(bool $forceRefresh = false, int $ttlSeconds = 600): array
    {
        $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . 'github_notice.json';
        $cached = $this->readCache($cacheFile);

        if (!$forceRefresh && $cached !== null && (time() - $cached['fetched_at']) < $ttlSeconds) {
            return [
                'ok' => true,
                'data' => $cached['data'],
                'cached' => true,
                'stale' => false,
                'error' => null,
            ];
        }

        $lastError = 'notice_fetch_failed';
        foreach (UpdateConfig::noticeFileUrls('notice.json', $this->repo, $this->noticeBranch) as $url) {
            $err = null;
            $raw = ($this->httpGet)($url, $err, 6);
            if (!is_string($raw) || trim($raw) === '') {
                $lastError = is_string($err) && $err !== '' ? $err : 'empty_response';
                continue;
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                $lastError = 'invalid_notice_json';
                continue;
            }

            $bundle = $this->normalizeNoticeBundle($decoded);
            $this->writeCache($cacheFile, $bundle);

            return [
                'ok' => true,
                'data' => $bundle,
                'cached' => false,
                'stale' => false,
                'error' => null,
            ];
        }

        if ($cached !== null) {
            return [
                'ok' => true,
                'data' => $cached['data'],
                'cached' => true,
                'stale' => true,
                'error' => $lastError,
            ];
        }

        return [
            'ok' => false,
            'data' => null,
            'cached' => false,
            'stale' => false,
            'error' => $lastError,
        ];
    }

    public function resolvePopupForVersion(
        array $noticeBundle,
        int $currentVersionCode,
        array $dismissedIds = [],
        ?int $now = null
    ): ?array {
        $popup = $noticeBundle['popup'] ?? null;
        if (!is_array($popup) || empty($popup['enabled'])) {
            return null;
        }

        $id = $this->sanitizePopupId((string) ($popup['id'] ?? ''));
        if ($id === '') {
            return null;
        }

        if (in_array($id, $dismissedIds, true)) {
            return null;
        }

        $maxVersionCode = isset($popup['max_version_code']) ? (int) $popup['max_version_code'] : 0;
        if ($maxVersionCode > 0 && $currentVersionCode > $maxVersionCode) {
            return null;
        }

        $expiresAt = trim((string) ($popup['expires_at'] ?? ''));
        if ($expiresAt !== '') {
            $timestamp = strtotime($expiresAt);
            $currentTime = $now ?? time();
            if ($timestamp !== false && $timestamp < $currentTime) {
                return null;
            }
        }

        $title = trim((string) ($popup['title'] ?? ''));
        $content = trim((string) ($popup['content'] ?? ''));
        if ($title === '' && $content === '') {
            return null;
        }

        return [
            'id' => $id,
            'title' => $title !== '' ? $title : '系统通知',
            'content' => $content,
            'url' => $this->sanitizeHttpUrl((string) ($popup['url'] ?? '')),
            'url_text' => trim((string) ($popup['url_text'] ?? '')) !== '' ? trim((string) $popup['url_text']) : '查看详情',
        ];
    }

    public function fetchVerifiedManifest(bool $forceRefresh = false, int $ttlSeconds = 1800): array
    {
        $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . 'github_manifest.json';
        $cached = $this->readCache($cacheFile);

        if (!$forceRefresh && $cached !== null && (time() - $cached['fetched_at']) < $ttlSeconds) {
            $verifyError = null;
            if ($this->validateManifest($cached['data'], $verifyError)) {
                return [
                    'ok' => true,
                    'data' => $cached['data'],
                    'cached' => true,
                    'stale' => false,
                    'error' => null,
                ];
            }
        }

        $lastError = 'manifest_fetch_failed';
        foreach (UpdateConfig::manifestUrls($this->repo) as $url) {
            $err = null;
            $raw = ($this->httpGet)($url, $err, 10);
            if (!is_string($raw) || trim($raw) === '') {
                $lastError = is_string($err) && $err !== '' ? $err : 'empty_response';
                continue;
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                $lastError = 'invalid_manifest_json';
                continue;
            }

            $verifyError = null;
            if (!$this->validateManifest($decoded, $verifyError)) {
                $lastError = $verifyError ?? 'invalid_manifest';
                if (in_array($lastError, ['sodium_extension_missing', 'manifest_public_key_not_configured', 'invalid_manifest_public_key'], true)) {
                    return [
                        'ok' => false,
                        'data' => null,
                        'cached' => false,
                        'stale' => false,
                        'error' => $lastError,
                    ];
                }
                continue;
            }

            $this->writeCache($cacheFile, $decoded);

            return [
                'ok' => true,
                'data' => $decoded,
                'cached' => false,
                'stale' => false,
                'error' => null,
            ];
        }

        if ($cached !== null) {
            $verifyError = null;
            if ($this->validateManifest($cached['data'], $verifyError)) {
                return [
                    'ok' => true,
                    'data' => $cached['data'],
                    'cached' => true,
                    'stale' => true,
                    'error' => $lastError,
                ];
            }
        }

        return [
            'ok' => false,
            'data' => null,
            'cached' => false,
            'stale' => false,
            'error' => $lastError,
        ];
    }

    public function downloadVerifiedPackage(array $manifest, string $destZipPath, ?callable $onAttempt = null): array
    {
        $verifyError = null;
        if (!$this->validateManifest($manifest, $verifyError)) {
            return [
                'ok' => false,
                'error' => $verifyError ?? 'invalid_manifest',
            ];
        }

        $asset = $manifest['asset'];
        $officialUrl = (string) $asset['download_url'];
        $expectedSha256 = strtolower((string) $asset['sha256']);
        $expectedSize = isset($asset['size']) ? (int) $asset['size'] : 0;
        $mirrors = isset($manifest['download_mirrors']) && is_array($manifest['download_mirrors'])
            ? $manifest['download_mirrors']
            : [];

        $candidates = UpdateConfig::buildDownloadCandidates($officialUrl, $mirrors, $this->repo);
        if (empty($candidates)) {
            return [
                'ok' => false,
                'error' => 'invalid_release_download_url',
            ];
        }

        $parentDir = dirname($destZipPath);
        if (!is_dir($parentDir)) {
            @mkdir($parentDir, 0775, true);
        }

        $partFile = $destZipPath . '.part';
        $lastError = 'download_failed';

        foreach ($candidates as $index => $candidate) {
            @unlink($partFile);
            if ($onAttempt !== null) {
                $onAttempt($index + 1, count($candidates), (bool) $candidate['via_mirror']);
            }

            $err = null;
            $ok = ($this->httpDownload)((string) $candidate['url'], $partFile, $err, 60);
            if (!$ok || !is_file($partFile) || filesize($partFile) <= 0) {
                @unlink($partFile);
                $lastError = is_string($err) && $err !== '' ? $err : 'download_failed';
                continue;
            }

            if ($expectedSize > 0 && (int) filesize($partFile) !== $expectedSize) {
                @unlink($partFile);
                $lastError = 'package_size_mismatch';
                continue;
            }

            $actualSha256 = strtolower((string) hash_file('sha256', $partFile));
            if (!hash_equals($expectedSha256, $actualSha256)) {
                @unlink($partFile);
                $lastError = 'package_sha256_mismatch';
                continue;
            }

            @unlink($destZipPath);
            if (!@rename($partFile, $destZipPath)) {
                @unlink($partFile);
                return [
                    'ok' => false,
                    'error' => 'package_save_failed',
                ];
            }

            return [
                'ok' => true,
                'error' => null,
                'via_mirror' => (bool) $candidate['via_mirror'],
            ];
        }

        return [
            'ok' => false,
            'error' => $lastError,
        ];
    }

    public function validateManifest(array $manifest, ?string &$error = null): bool
    {
        if (!ManifestSigner::verify($manifest, $this->publicKey, $error)) {
            return false;
        }

        $manifestRepo = trim((string) ($manifest['repo'] ?? ''));
        if (strcasecmp($manifestRepo, $this->repo) !== 0) {
            $error = 'manifest_repo_mismatch';
            return false;
        }

        $versionCode = isset($manifest['version_code']) ? (int) $manifest['version_code'] : 0;
        $versionName = trim((string) ($manifest['version_name'] ?? ''));
        if ($versionCode <= 0 || $versionName === '') {
            $error = 'manifest_version_invalid';
            return false;
        }

        $asset = $manifest['asset'] ?? null;
        if (!is_array($asset)) {
            $error = 'manifest_asset_missing';
            return false;
        }

        $sha256 = strtolower(trim((string) ($asset['sha256'] ?? '')));
        if (!preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            $error = 'manifest_sha256_invalid';
            return false;
        }

        $downloadUrl = trim((string) ($asset['download_url'] ?? ''));
        if (!UpdateConfig::isValidOfficialReleaseUrl($downloadUrl, $this->repo)) {
            $error = 'manifest_download_url_invalid';
            return false;
        }

        $error = null;
        return true;
    }

    public static function errorLabel(string $code): string
    {
        $map = [
            'sodium_extension_missing' => '当前 PHP 环境未启用 sodium 扩展，无法验证更新签名',
            'manifest_public_key_not_configured' => '尚未配置更新签名公钥，请先在 includes/update_config.php 中填写 UPDATE_MANIFEST_PUBLIC_KEY',
            'invalid_manifest_public_key' => '更新签名公钥格式无效',
            'missing_manifest_signature' => '远端更新清单缺少数字签名',
            'unsupported_signature_algorithm' => '不支持的更新清单签名算法',
            'invalid_signature_encoding' => '更新清单签名格式无效',
            'invalid_manifest_signature' => '更新清单数字签名校验失败，已拒绝继续更新',
            'manifest_repo_mismatch' => '更新清单与当前仓库不匹配',
            'manifest_version_invalid' => '更新清单中的版本号信息无效',
            'manifest_asset_missing' => '更新清单缺少更新包信息',
            'manifest_sha256_invalid' => '更新清单中的校验哈希无效',
            'manifest_download_url_invalid' => '更新包地址不是官方仓库发布链接',
            'package_size_mismatch' => '更新包大小校验不匹配',
            'package_sha256_mismatch' => '更新包 SHA256 完整性校验失败',
            'invalid_release_download_url' => '无法构造有效的更新包下载地址',
            'invalid_manifest_json' => '更新清单 JSON 解析失败',
            'invalid_notice_json' => '公告 JSON 解析失败',
            'cannot_write_file' => '无法写入临时更新文件，请检查 includes/cache 目录权限',
            'package_save_failed' => '保存更新包失败，请检查目录权限',
        ];

        return $map[$code] ?? ('网络请求失败：' . $code);
    }

    private function normalizeNoticeBundle(array $decoded): array
    {
        $notices = [];
        $rawNotices = $decoded['notices'] ?? [];
        if (is_array($rawNotices)) {
            foreach ($rawNotices as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $title = trim((string) ($item['title'] ?? ''));
                $content = trim((string) ($item['content'] ?? ''));
                if ($title === '' && $content === '') {
                    continue;
                }
                $notices[] = [
                    'id' => trim((string) ($item['id'] ?? '')),
                    'title' => $title,
                    'content' => $content,
                    'url' => $this->sanitizeHttpUrl((string) ($item['url'] ?? '')),
                ];
            }
        }

        $popup = null;
        if (isset($decoded['popup']) && is_array($decoded['popup'])) {
            $rawPopup = $decoded['popup'];
            $rawEnabled = $rawPopup['enabled'] ?? false;
            $enabled = is_bool($rawEnabled)
                ? $rawEnabled
                : in_array(strtolower(trim((string) $rawEnabled)), ['1', 'true', 'on', 'yes'], true);
            $popup = [
                'enabled' => $enabled,
                'id' => $this->sanitizePopupId((string) ($rawPopup['id'] ?? '')),
                'title' => trim((string) ($rawPopup['title'] ?? '')),
                'content' => trim((string) ($rawPopup['content'] ?? '')),
                'url' => $this->sanitizeHttpUrl((string) ($rawPopup['url'] ?? '')),
                'url_text' => trim((string) ($rawPopup['url_text'] ?? '')),
                'max_version_code' => isset($rawPopup['max_version_code']) ? (int) $rawPopup['max_version_code'] : 0,
                'expires_at' => trim((string) ($rawPopup['expires_at'] ?? '')),
            ];
        }

        return [
            'updated_at' => trim((string) ($decoded['updated_at'] ?? '')),
            'notices' => $notices,
            'popup' => $popup,
        ];
    }

    private function sanitizeHttpUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || !preg_match('/^https?:\/\//i', $trimmed)) {
            return '';
        }

        return filter_var($trimmed, FILTER_VALIDATE_URL) !== false ? $trimmed : '';
    }

    private function sanitizePopupId(string $id): string
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '', trim($id)) ?? '';
    }

    private function readCache(string $filePath): ?array
    {
        if (!is_file($filePath)) {
            return null;
        }

        $raw = @file_get_contents($filePath);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['fetched_at'], $decoded['data']) || !is_array($decoded['data'])) {
            return null;
        }

        return [
            'fetched_at' => (int) $decoded['fetched_at'],
            'data' => $decoded['data'],
        ];
    }

    private function writeCache(string $filePath, array $data): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }

        $payload = json_encode(
            [
                'fetched_at' => time(),
                'data' => $data,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        if (!is_string($payload)) {
            return;
        }

        $tmpFile = $filePath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpFile, $payload) !== false) {
            @rename($tmpFile, $filePath);
        } else {
            @unlink($tmpFile);
        }
    }

    private function curlGet(string $url, ?string &$error = null, int $timeout = 6): string|false
    {
        if (!function_exists('curl_init')) {
            $error = 'curl_extension_missing';
            return false;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(4, $timeout));
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        $this->applyCurlSslOptions($ch);
        curl_setopt($ch, CURLOPT_USERAGENT, 'KnotholeDisk/' . UpdateConfig::appVersion());
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);

        $data = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($data === false || $errno !== 0) {
            $error = $errno !== 0 ? ($errno . ':' . $err) : 'curl_exec_failed';
            return false;
        }

        if ($httpCode >= 400) {
            $error = 'http_' . $httpCode;
            return false;
        }

        return (string) $data;
    }

    private function curlDownload(string $url, string $savePath, ?string &$error = null, int $timeout = 60): bool
    {
        if (!function_exists('curl_init')) {
            $error = 'curl_extension_missing';
            return false;
        }

        $fp = @fopen($savePath, 'wb');
        if (!$fp) {
            $error = 'cannot_write_file';
            return false;
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        $this->applyCurlSslOptions($ch);
        curl_setopt($ch, CURLOPT_USERAGENT, 'KnotholeDisk/' . UpdateConfig::appVersion());

        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($ok === false || $errno !== 0) {
            @unlink($savePath);
            $error = $errno !== 0 ? ($errno . ':' . $err) : 'curl_exec_failed';
            return false;
        }

        if ($httpCode >= 400) {
            @unlink($savePath);
            $error = 'http_' . $httpCode;
            return false;
        }

        if (!is_file($savePath) || filesize($savePath) <= 0) {
            @unlink($savePath);
            $error = 'empty_file';
            return false;
        }

        return true;
    }

    private function applyCurlSslOptions(\CurlHandle $ch): void
    {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        if (
            defined('CURLSSLOPT_NATIVE_CA')
            && trim((string) ini_get('curl.cainfo')) === ''
            && trim((string) ini_get('openssl.cafile')) === ''
        ) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
    }
}
