<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

use CurlHandle;

final class UpdateHttpTransport
{
    private $httpGet;
    private $httpDownload;

    public function __construct(?callable $httpGet = null, ?callable $httpDownload = null)
    {
        $this->httpGet = $httpGet ?? [$this, 'curlGet'];
        $this->httpDownload = $httpDownload ?? [$this, 'curlDownload'];
    }

    public function noticeUrls(string $fileName, string $repo, string $branch): array
    {
        return UpdateConfig::noticeFileUrls($fileName, $repo, $branch);
    }

    public function manifestUrls(string $repo): array
    {
        return UpdateConfig::manifestUrls($repo);
    }

    public function downloadCandidates(string $officialUrl, array $mirrors, string $repo): array
    {
        return UpdateConfig::buildDownloadCandidates($officialUrl, $mirrors, $repo);
    }

    public function get(string $url, ?string &$error = null, int $timeout = 6): string|false
    {
        return ($this->httpGet)($url, $error, $timeout);
    }

    public function download(string $url, string $savePath, ?string &$error = null, int $timeout = 60): bool
    {
        return (bool) ($this->httpDownload)($url, $savePath, $error, $timeout);
    }

    public function fetchFirstJson(
        array $urls,
        int $timeout,
        string $defaultError,
        string $invalidJsonError,
        ?callable $validator = null,
        array $fatalErrors = []
    ): array {
        $lastError = $defaultError;
        foreach ($urls as $url) {
            $err = null;
            $raw = $this->get((string) $url, $err, $timeout);
            if (!is_string($raw) || trim($raw) === '') {
                $lastError = self::resolveHttpError($err, UpdateError::EMPTY_RESPONSE);
                continue;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                $lastError = $invalidJsonError;
                continue;
            }
            if ($validator !== null) {
                $verifyError = $validator($decoded);
                if (is_string($verifyError) && $verifyError !== '') {
                    $lastError = $verifyError;
                    if (in_array($lastError, $fatalErrors, true)) {
                        return ['ok' => false, 'data' => null, 'error' => $lastError, 'fatal' => true];
                    }
                    continue;
                }
            }
            return ['ok' => true, 'data' => $decoded, 'error' => null, 'fatal' => false];
        }
        return ['ok' => false, 'data' => null, 'error' => $lastError, 'fatal' => false];
    }

    public function downloadVerifiedFromCandidates(
        array $candidates,
        string $destZipPath,
        int $expectedSize,
        string $expectedSha256,
        ?callable $onAttempt = null,
        int $timeout = 60
    ): array {
        $parentDir = dirname($destZipPath);
        if (!is_dir($parentDir)) {
            @mkdir($parentDir, 0775, true);
        }
        $partFile = $destZipPath . '.part';
        $lastError = UpdateError::DOWNLOAD_FAILED;
        $total = count($candidates);
        foreach ($candidates as $index => $candidate) {
            @unlink($partFile);
            if ($onAttempt !== null) {
                $onAttempt($index + 1, $total, (bool) $candidate['via_mirror']);
            }
            $err = null;
            $ok = $this->download((string) $candidate['url'], $partFile, $err, $timeout);
            if (!$ok || !is_file($partFile) || filesize($partFile) <= 0) {
                @unlink($partFile);
                $lastError = self::resolveHttpError($err, UpdateError::DOWNLOAD_FAILED);
                continue;
            }
            if ($expectedSize > 0 && (int) filesize($partFile) !== $expectedSize) {
                @unlink($partFile);
                $lastError = UpdateError::PACKAGE_SIZE_MISMATCH;
                continue;
            }
            $actualSha256 = strtolower((string) hash_file('sha256', $partFile));
            if (!hash_equals($expectedSha256, $actualSha256)) {
                @unlink($partFile);
                $lastError = UpdateError::PACKAGE_SHA256_MISMATCH;
                continue;
            }
            @unlink($destZipPath);
            if (!@rename($partFile, $destZipPath)) {
                @unlink($partFile);
                return ['ok' => false, 'error' => UpdateError::PACKAGE_SAVE_FAILED];
            }
            return ['ok' => true, 'error' => null, 'via_mirror' => (bool) $candidate['via_mirror']];
        }
        return ['ok' => false, 'error' => $lastError];
    }

    public static function resolveHttpError(mixed $err, string $fallback): string
    {
        return is_string($err) && $err !== '' ? $err : $fallback;
    }

    private function curlGet(string $url, ?string &$error = null, int $timeout = 6): string|false
    {
        if (!function_exists('curl_init')) {
            $error = UpdateError::CURL_EXTENSION_MISSING;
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
            $error = $errno !== 0 ? ($errno . ':' . $err) : UpdateError::CURL_EXEC_FAILED;
            return false;
        }
        if ($httpCode >= 400) {
            $error = UpdateError::HTTP_PREFIX . $httpCode;
            return false;
        }
        return (string) $data;
    }

    private function curlDownload(string $url, string $savePath, ?string &$error = null, int $timeout = 60): bool
    {
        if (!function_exists('curl_init')) {
            $error = UpdateError::CURL_EXTENSION_MISSING;
            return false;
        }
        $fp = @fopen($savePath, 'wb');
        if (!$fp) {
            $error = UpdateError::CANNOT_WRITE_FILE;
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
            $error = $errno !== 0 ? ($errno . ':' . $err) : UpdateError::CURL_EXEC_FAILED;
            return false;
        }
        if ($httpCode >= 400) {
            @unlink($savePath);
            $error = UpdateError::HTTP_PREFIX . $httpCode;
            return false;
        }
        if (!is_file($savePath) || filesize($savePath) <= 0) {
            @unlink($savePath);
            $error = UpdateError::EMPTY_FILE;
            return false;
        }
        return true;
    }

    private function applyCurlSslOptions(CurlHandle $ch): void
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
