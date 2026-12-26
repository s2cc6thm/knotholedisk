<?php

declare(strict_types=1);

namespace KnotholeDisk\Update;

final class GitHubUpdateClient
{
    private const FATAL_MANIFEST_ERRORS = [
        UpdateError::SODIUM_EXTENSION_MISSING,
        UpdateError::MANIFEST_PUBLIC_KEY_NOT_CONFIGURED,
        UpdateError::INVALID_MANIFEST_PUBLIC_KEY,
    ];

    private string $cacheDir;
    private string $repo;
    private string $noticeBranch;
    private string $publicKey;
    private UpdateHttpTransport $transport;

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
        $this->transport = new UpdateHttpTransport($httpGet, $httpDownload);
    }

    public function fetchNoticeBundle(bool $forceRefresh = false, int $ttlSeconds = 600): array
    {
        return $this->fetchCachedJson(
            $this->cacheDir . DIRECTORY_SEPARATOR . UpdateConfig::NOTICE_CACHE_FILE,
            $forceRefresh,
            $ttlSeconds,
            $this->transport->noticeUrls('notice.json', $this->repo, $this->noticeBranch),
            6,
            UpdateError::NOTICE_FETCH_FAILED,
            UpdateError::INVALID_NOTICE_JSON,
            null,
            [],
            fn (array $decoded): array => $this->normalizeNoticeBundle($decoded)
        );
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
        if ($id === '' || in_array($id, $dismissedIds, true)) {
            return null;
        }
        $maxVersionCode = isset($popup['max_version_code']) ? (int) $popup['max_version_code'] : 0;
        if ($maxVersionCode > 0 && $currentVersionCode > $maxVersionCode) {
            return null;
        }
        $expiresAt = trim((string) ($popup['expires_at'] ?? ''));
        if ($expiresAt !== '') {
            $timestamp = strtotime($expiresAt);
            if ($timestamp !== false && $timestamp < ($now ?? time())) {
                return null;
            }
        }
        $title = trim((string) ($popup['title'] ?? ''));
        $content = trim((string) ($popup['content'] ?? ''));
        if ($title === '' && $content === '') {
            return null;
        }
        $urlText = trim((string) ($popup['url_text'] ?? ''));
        return [
            'id' => $id,
            'title' => $title !== '' ? $title : '系统通知',
            'content' => $content,
            'url' => $this->sanitizeHttpUrl((string) ($popup['url'] ?? '')),
            'url_text' => $urlText !== '' ? $urlText : '查看详情',
        ];
    }

    public function fetchVerifiedManifest(bool $forceRefresh = false, int $ttlSeconds = 1800): array
    {
        $validator = function (array $decoded): ?string {
            $verifyError = null;
            return $this->validateManifest($decoded, $verifyError) ? null : ($verifyError ?? UpdateError::INVALID_MANIFEST);
        };
        return $this->fetchCachedJson(
            $this->cacheDir . DIRECTORY_SEPARATOR . UpdateConfig::MANIFEST_CACHE_FILE,
            $forceRefresh,
            $ttlSeconds,
            $this->transport->manifestUrls($this->repo),
            10,
            UpdateError::MANIFEST_FETCH_FAILED,
            UpdateError::INVALID_MANIFEST_JSON,
            $validator,
            self::FATAL_MANIFEST_ERRORS
        );
    }

    public function downloadVerifiedPackage(array $manifest, string $destZipPath, ?callable $onAttempt = null): array
    {
        $verifyError = null;
        if (!$this->validateManifest($manifest, $verifyError)) {
            return ['ok' => false, 'error' => $verifyError ?? UpdateError::INVALID_MANIFEST];
        }
        $asset = $manifest['asset'];
        $mirrors = isset($manifest['download_mirrors']) && is_array($manifest['download_mirrors']) ? $manifest['download_mirrors'] : [];
        $candidates = $this->transport->downloadCandidates((string) $asset['download_url'], $mirrors, $this->repo);
        if (empty($candidates)) {
            return ['ok' => false, 'error' => UpdateError::INVALID_RELEASE_DOWNLOAD_URL];
        }
        return $this->transport->downloadVerifiedFromCandidates(
            $candidates,
            $destZipPath,
            isset($asset['size']) ? (int) $asset['size'] : 0,
            strtolower((string) $asset['sha256']),
            $onAttempt,
            60
        );
    }

    public function validateManifest(array $manifest, ?string &$error = null): bool
    {
        if (!ManifestSigner::verify($manifest, $this->publicKey, $error)) {
            return false;
        }
        if (strcasecmp(trim((string) ($manifest['repo'] ?? '')), $this->repo) !== 0) {
            $error = UpdateError::MANIFEST_REPO_MISMATCH;
            return false;
        }
        $versionCode = isset($manifest['version_code']) ? (int) $manifest['version_code'] : 0;
        $versionName = trim((string) ($manifest['version_name'] ?? ''));
        if ($versionCode <= 0 || $versionName === '') {
            $error = UpdateError::MANIFEST_VERSION_INVALID;
            return false;
        }
        $asset = $manifest['asset'] ?? null;
        if (!is_array($asset)) {
            $error = UpdateError::MANIFEST_ASSET_MISSING;
            return false;
        }
        if (!preg_match('/^[a-f0-9]{64}$/', strtolower(trim((string) ($asset['sha256'] ?? ''))))) {
            $error = UpdateError::MANIFEST_SHA256_INVALID;
            return false;
        }
        if (!UpdateConfig::isValidOfficialReleaseUrl(trim((string) ($asset['download_url'] ?? '')), $this->repo)) {
            $error = UpdateError::MANIFEST_DOWNLOAD_URL_INVALID;
            return false;
        }
        $error = null;
        return true;
    }

    public static function errorLabel(string $code): string
    {
        $map = [
            UpdateError::SODIUM_EXTENSION_MISSING => '当前 PHP 环境未启用 sodium 扩展，无法验证更新签名',
            UpdateError::MANIFEST_PUBLIC_KEY_NOT_CONFIGURED => '尚未配置更新签名公钥，请先在 config/update.php 中填写 UPDATE_MANIFEST_PUBLIC_KEY',
            UpdateError::INVALID_MANIFEST_PUBLIC_KEY => '更新签名公钥格式无效',
            UpdateError::MISSING_MANIFEST_SIGNATURE => '远端更新清单缺少数字签名',
            UpdateError::UNSUPPORTED_SIGNATURE_ALGORITHM => '不支持的更新清单签名算法',
            UpdateError::INVALID_SIGNATURE_ENCODING => '更新清单签名格式无效',
            UpdateError::INVALID_MANIFEST_SIGNATURE => '更新清单数字签名校验失败，已拒绝继续更新',
            UpdateError::MANIFEST_REPO_MISMATCH => '更新清单与当前仓库不匹配',
            UpdateError::MANIFEST_VERSION_INVALID => '更新清单中的版本号信息无效',
            UpdateError::MANIFEST_ASSET_MISSING => '更新清单缺少更新包信息',
            UpdateError::MANIFEST_SHA256_INVALID => '更新清单中的校验哈希无效',
            UpdateError::MANIFEST_DOWNLOAD_URL_INVALID => '更新包地址不是官方仓库发布链接',
            UpdateError::PACKAGE_SIZE_MISMATCH => '更新包大小校验不匹配',
            UpdateError::PACKAGE_SHA256_MISMATCH => '更新包 SHA256 完整性校验失败',
            UpdateError::INVALID_RELEASE_DOWNLOAD_URL => '无法构造有效的更新包下载地址',
            UpdateError::INVALID_MANIFEST_JSON => '更新清单 JSON 解析失败',
            UpdateError::INVALID_NOTICE_JSON => '公告 JSON 解析失败',
            UpdateError::CANNOT_WRITE_FILE => '无法写入临时更新文件，请检查 storage/cache 目录权限',
            UpdateError::PACKAGE_SAVE_FAILED => '保存更新包失败，请检查目录权限',
        ];
        return $map[$code] ?? ('网络请求失败：' . $code);
    }

    private function fetchCachedJson(
        string $cacheFile,
        bool $forceRefresh,
        int $ttlSeconds,
        array $urls,
        int $timeout,
        string $defaultError,
        string $invalidJsonError,
        ?callable $validator = null,
        array $fatalErrors = [],
        ?callable $normalizer = null
    ): array {
        $cached = $this->readCache($cacheFile);
        $cachedValid = $cached !== null && ($validator === null || $validator($cached['data']) === null);
        if (!$forceRefresh && $cachedValid && (time() - $cached['fetched_at']) < $ttlSeconds) {
            return ['ok' => true, 'data' => $cached['data'], 'cached' => true, 'stale' => false, 'error' => null];
        }
        $result = $this->transport->fetchFirstJson($urls, $timeout, $defaultError, $invalidJsonError, $validator, $fatalErrors);
        if ($result['ok']) {
            $data = $normalizer !== null ? $normalizer($result['data']) : $result['data'];
            $this->writeCache($cacheFile, $data);
            return ['ok' => true, 'data' => $data, 'cached' => false, 'stale' => false, 'error' => null];
        }
        if (empty($result['fatal']) && $cachedValid) {
            return ['ok' => true, 'data' => $cached['data'], 'cached' => true, 'stale' => true, 'error' => (string) $result['error']];
        }
        return ['ok' => false, 'data' => null, 'cached' => false, 'stale' => false, 'error' => (string) $result['error']];
    }

    private function normalizeNoticeBundle(array $decoded): array
    {
        $notices = [];
        foreach (is_array($decoded['notices'] ?? null) ? $decoded['notices'] : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            $content = trim((string) ($item['content'] ?? ''));
            if ($title !== '' || $content !== '') {
                $notices[] = ['id' => trim((string) ($item['id'] ?? '')), 'title' => $title, 'content' => $content, 'url' => $this->sanitizeHttpUrl((string) ($item['url'] ?? ''))];
            }
        }
        $popup = null;
        if (isset($decoded['popup']) && is_array($decoded['popup'])) {
            $rawPopup = $decoded['popup'];
            $rawEnabled = $rawPopup['enabled'] ?? false;
            $enabled = is_bool($rawEnabled) ? $rawEnabled : in_array(strtolower(trim((string) $rawEnabled)), ['1', 'true', 'on', 'yes'], true);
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
        return ['updated_at' => trim((string) ($decoded['updated_at'] ?? '')), 'notices' => $notices, 'popup' => $popup];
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
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($decoded) || !isset($decoded['fetched_at'], $decoded['data']) || !is_array($decoded['data'])) {
            return null;
        }
        return ['fetched_at' => (int) $decoded['fetched_at'], 'data' => $decoded['data']];
    }

    private function writeCache(string $filePath, array $data): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
        $payload = json_encode(['fetched_at' => time(), 'data' => $data], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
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
}
