<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

final class UpdateConfig
{
    public const DEFAULT_REPO = 's2cc6thm/knotholedisk';
    public const DEFAULT_MAIN_BRANCH = 'main';
    public const DEFAULT_META_BRANCH = 'meta';
    public const APP_VERSION = '1.0.0';
    public const VERSION_CODE = 1001;

    private const DEFAULT_DOWNLOAD_MIRRORS = [
        'https://gh-proxy.com/',
        'https://gh-proxy.org/',
        'https://github.akams.cn/',
        'https://ghproxy.net/',
    ];

    private const PROTECTED_PATHS = [
        'config.php',
        'install/install.lock',
        'private_uploads',
        'includes/cache',
        '.git',
        '.env',
    ];

    public static function repo(): string
    {
        if (defined('UPDATE_GITHUB_REPO') && is_string(UPDATE_GITHUB_REPO) && trim(UPDATE_GITHUB_REPO) !== '') {
            return trim(UPDATE_GITHUB_REPO);
        }

        return self::DEFAULT_REPO;
    }

    public static function noticeBranch(): string
    {
        if (defined('UPDATE_NOTICE_BRANCH') && is_string(UPDATE_NOTICE_BRANCH) && trim(UPDATE_NOTICE_BRANCH) !== '') {
            return trim(UPDATE_NOTICE_BRANCH);
        }

        return self::DEFAULT_MAIN_BRANCH;
    }

    public static function metaBranch(): string
    {
        if (defined('UPDATE_META_BRANCH') && is_string(UPDATE_META_BRANCH) && trim(UPDATE_META_BRANCH) !== '') {
            return trim(UPDATE_META_BRANCH);
        }

        return self::DEFAULT_META_BRANCH;
    }

    public static function manifestPublicKey(): string
    {
        if (defined('UPDATE_MANIFEST_PUBLIC_KEY') && is_string(UPDATE_MANIFEST_PUBLIC_KEY)) {
            return trim(UPDATE_MANIFEST_PUBLIC_KEY);
        }

        return '';
    }

    public static function noticeFileUrls(string $fileName = 'notice.json', ?string $repo = null, ?string $branch = null): array
    {
        $repoName = trim($repo ?? self::repo(), '/');
        $branchName = trim($branch ?? self::noticeBranch(), '/');
        $cleanFile = ltrim($fileName, '/');

        return [
            "https://fastly.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://gcore.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://testingcf.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://raw.githubusercontent.com/{$repoName}/{$branchName}/{$cleanFile}",
        ];
    }

    public static function metaFileUrls(string $fileName, ?string $repo = null, ?string $branch = null): array
    {
        $repoName = trim($repo ?? self::repo(), '/');
        $branchName = trim($branch ?? self::metaBranch(), '/');
        $cleanFile = ltrim($fileName, '/');

        return [
            "https://fastly.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://gcore.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://testingcf.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://raw.githubusercontent.com/{$repoName}/{$branchName}/{$cleanFile}",
        ];
    }

    public static function defaultDownloadMirrors(): array
    {
        return self::DEFAULT_DOWNLOAD_MIRRORS;
    }

    public static function isValidOfficialReleaseUrl(string $url, ?string $repo = null): bool
    {
        $repoName = trim($repo ?? self::repo(), '/');
        $prefix = "https://github.com/{$repoName}/releases/download/";

        if (!str_starts_with($url, $prefix)) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        return ($parts['scheme'] ?? '') === 'https'
            && strtolower((string) ($parts['host'] ?? '')) === 'github.com'
            && empty($parts['user'])
            && empty($parts['pass'])
            && empty($parts['query'])
            && empty($parts['fragment']);
    }

    public static function normalizeMirrorPrefix(string $mirror): ?string
    {
        $trimmed = trim($mirror);
        if ($trimmed === '') {
            return null;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme !== 'https' || $host === '') {
            return null;
        }
        if (!empty($parts['user']) || !empty($parts['pass']) || !empty($parts['query']) || !empty($parts['fragment'])) {
            return null;
        }
        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = isset($parts['path']) ? rtrim((string) $parts['path'], '/') . '/' : '/';

        return "https://{$host}{$port}{$path}";
    }

    public static function buildDownloadCandidates(
        string $officialUrl,
        array $manifestMirrors = [],
        ?string $repo = null
    ): array {
        if (!self::isValidOfficialReleaseUrl($officialUrl, $repo)) {
            return [];
        }

        $prefixes = [];
        foreach (array_merge($manifestMirrors, self::DEFAULT_DOWNLOAD_MIRRORS) as $candidate) {
            if (!is_string($candidate)) {
                continue;
            }
            $normalized = self::normalizeMirrorPrefix($candidate);
            if ($normalized !== null && !in_array($normalized, $prefixes, true)) {
                $prefixes[] = $normalized;
            }
        }

        $urls = [];
        foreach ($prefixes as $prefix) {
            $urls[] = [
                'url' => $prefix . $officialUrl,
                'via_mirror' => true,
            ];
        }

        $urls[] = [
            'url' => $officialUrl,
            'via_mirror' => false,
        ];

        return $urls;
    }

    public static function protectedPaths(): array
    {
        return self::PROTECTED_PATHS;
    }
}
