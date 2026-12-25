<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\File\FileLimits;

final class WebDavHttp
{
    public static function fail(int $status, string $message = ''): never
    {
        http_response_code($status);
        if ($message !== '') {
            header('Content-Type: text/plain; charset=utf-8');
            echo $message;
        }
        exit;
    }

    public static function parseRequestPath(array $server): array
    {
        $uriPath = (string) (parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        $base = rtrim(dirname((string) ($server['SCRIPT_NAME'] ?? '/webdav.php')), '/\\');
        $prefix = $base . '/webdav';
        if ($uriPath === $prefix || str_starts_with($uriPath, $prefix . '/')) {
            $uriPath = substr($uriPath, strlen($prefix));
        } elseif (str_starts_with($uriPath, $base . '/webdav.php')) {
            $uriPath = substr($uriPath, strlen($base . '/webdav.php'));
        }
        $parts = [];
        foreach (explode('/', trim($uriPath, '/')) as $part) {
            if ($part === '') {
                continue;
            }
            $decoded = rawurldecode($part);
            if ($decoded === '.' || $decoded === '..' || preg_match('/[\x00-\x1f\\\\\/]/u', $decoded) === 1) {
                self::fail(400, 'Invalid path');
            }
            $parts[] = $decoded;
        }
        return $parts;
    }

    public static function destinationParts(array $server): array
    {
        $destination = (string) ($server['HTTP_DESTINATION'] ?? '');
        if ($destination === '') {
            self::fail(400);
        }
        $destinationUrl = parse_url($destination);
        if (!is_array($destinationUrl)) {
            self::fail(502);
        }
        $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
        $destinationHost = strtolower((string) ($destinationUrl['host'] ?? $host));
        if ($destinationHost !== $host) {
            self::fail(502);
        }
        $path = (string) ($destinationUrl['path'] ?? '');
        $base = rtrim(dirname((string) ($server['SCRIPT_NAME'] ?? '/webdav.php')), '/\\');
        $prefix = $base . '/webdav/';
        if (!str_starts_with($path, $prefix)) {
            self::fail(502);
        }
        $parts = array_values(array_filter(
            array_map('rawurldecode', explode('/', trim(substr($path, strlen($prefix)), '/'))),
            static fn (string $part): bool => $part !== ''
        ));
        foreach ($parts as $part) {
            if ($part === '.' || $part === '..' || preg_match('/[\x00-\x1f\\\\\/]/u', $part) === 1) {
                self::fail(400);
            }
        }
        if ($parts === []) {
            self::fail(409);
        }
        return $parts;
    }

    public static function buildHref(array $server, array $parts, bool $collection): string
    {
        $base = rtrim(dirname((string) ($server['SCRIPT_NAME'] ?? '/webdav.php')), '/\\') . '/webdav/';
        $href = $base . implode('/', array_map('rawurlencode', $parts));
        return $collection ? rtrim($href, '/') . '/' : $href;
    }

    public static function readStreamToTempFile(): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dav_');
        if ($tmp === false) {
            self::fail(500);
        }
        $input = fopen('php://input', 'rb');
        $output = fopen($tmp, 'wb');
        if ($input === false || $output === false) {
            @unlink($tmp);
            self::fail(500);
        }
        $size = 0;
        while (!feof($input)) {
            $chunk = fread($input, FileLimits::MEGABYTE_BYTES);
            if ($chunk === false) {
                break;
            }
            $size += strlen($chunk);
            if ($size > FileLimits::WEBDAV_MAX_UPLOAD_BYTES) {
                fclose($input);
                fclose($output);
                @unlink($tmp);
                self::fail(413);
            }
            fwrite($output, $chunk);
        }
        fclose($input);
        fclose($output);
        return [$tmp, $size];
    }
}
