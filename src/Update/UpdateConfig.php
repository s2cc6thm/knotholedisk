<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

final class UpdateConfig
{
    public const DEFAULT_REPO = 's2cc6thm/knotholedisk';
    public const DEFAULT_MAIN_BRANCH = 'main';
    public const NOTICE_CACHE_FILE = 'github_notice.json';
    public const MANIFEST_CACHE_FILE = 'github_manifest.json';

    private const DEFAULT_DOWNLOAD_MIRRORS = [
        'https://gh-proxy.com/',
        'https://gh-proxy.org/',
        'https://ghproxy.net/',
        'https://github.akams.cn/',
    ];

    private const MANIFEST_RELEASE_MIRRORS = [
        'https://gh-proxy.com/',
        'https://gh-proxy.org/',
        'https://ghproxy.net/',
    ];

    private const PROTECTED_PATHS = [
        'config.php',
        'install/install.lock',
        'private_uploads',
        'storage/cache',
        '.git',
        '.env',
    ];

    public static function appVersion(): string
    {
        if (!defined('APP_VERSION')) {
            require_once dirname(__DIR__, 2) . '/config/version.php';
        }

        return defined('APP_VERSION') ? (string) APP_VERSION : '0.0.0';
    }

    public static function repo(): string
    {
        if (defined('UPDATE_GITHUB_REPO')) {
            $repo = trim(UPDATE_GITHUB_REPO);
            if ($repo !== '') {
                return $repo;
            }
        }

        return self::DEFAULT_REPO;
    }

    public static function noticeBranch(): string
    {
        if (defined('UPDATE_NOTICE_BRANCH')) {
            $branch = trim(UPDATE_NOTICE_BRANCH);
            if ($branch !== '') {
                return $branch;
            }
        }

        return self::DEFAULT_MAIN_BRANCH;
    }

    public static function manifestUrls(?string $repo = null): array
    {
        $repoName = trim($repo ?? self::repo(), '/');
        $official = "https://github.com/{$repoName}/releases/latest/download/manifest.json";
        $urls = [];
        foreach (self::MANIFEST_RELEASE_MIRRORS as $prefix) {
            $urls[] = $prefix . $official;
        }
        $urls[] = $official;

        return $urls;
    }

    public static function manifestPublicKey(): string
    {
        if (defined('UPDATE_MANIFEST_PUBLIC_KEY')) {
            return trim(UPDATE_MANIFEST_PUBLIC_KEY);
        }

        return '';
    }

    public static function noticeFileUrls(string $fileName = 'notice.json', ?string $repo = null, ?string $branch = null): array
    {
        $repoName = trim($repo ?? self::repo(), '/');
        $branchName = trim($branch ?? self::noticeBranch(), '/');
        $cleanFile = ltrim($fileName, '/');
        $rawUrl = "https://raw.githubusercontent.com/{$repoName}/{$branchName}/{$cleanFile}";

        return [
            "https://gh-proxy.com/{$rawUrl}",
            "https://gh-proxy.org/{$rawUrl}",
            $rawUrl,
            "https://fastly.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://gcore.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
            "https://testingcf.jsdelivr.net/gh/{$repoName}@{$branchName}/{$cleanFile}",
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
