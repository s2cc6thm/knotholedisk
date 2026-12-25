<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;

final class ApiHelper
{
    public static function respond(int $code, string $msg, mixed $data = null): never
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        echo json_encode(
            ['code' => $code, 'msg' => $msg, 'data' => $data],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    public static function success(mixed $data = null): never
    {
        self::respond(ApiCode::OK->value, 'ok', $data);
    }

    public static function error(int $code, string $msg): never
    {
        self::respond($code, $msg, null);
    }

    public static function readParams(): array
    {
        $params = array_merge($_GET, $_POST);
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (strpos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $params = array_merge($params, $decoded);
                }
            }
        }
        return $params;
    }

    public static function applyCors(array $conf): void
    {
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $allowed = self::allowedHosts($conf);
        if ($origin !== '') {
            $host = self::extractHost($origin);
            if ($allowed !== [] && !in_array($host, $allowed, true)) {
                self::error(ApiCode::ERROR->value, '来源域名不在白名单中');
            }
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Max-Age: 86400');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
                http_response_code(204);
                exit;
            }
        } elseif ($referer !== '' && $allowed !== []) {
            $host = self::extractHost($referer);
            if (!in_array($host, $allowed, true)) {
                self::error(ApiCode::ERROR->value, '来源域名不在白名单中');
            }
        }
    }

    public static function fail(string $message, int $code = ApiCode::ERROR->value): never
    {
        throw new CloudApiException($message, $code);
    }

    public static function text(array $params, string $key, string $default = ''): string
    {
        if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key])) {
            return $default;
        }
        return trim((string) $params[$key]);
    }

    public static function int(array $params, string $key, int $default = 0): int
    {
        if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key])) {
            return $default;
        }
        return intval($params[$key]);
    }

    public static function ids(array $params, string $key): array
    {
        if (!isset($params[$key])) {
            return [];
        }
        $raw = $params[$key];
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $id = intval($value);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    public static function pagination(array $params, int $defaultLimit = 20, int $maxLimit = 100): array
    {
        $page = max(1, self::int($params, 'page', 1));
        $limit = self::int($params, 'limit', $defaultLimit);
        if ($limit < 1) {
            $limit = $defaultLimit;
        }
        if ($limit > $maxLimit) {
            $limit = $maxLimit;
        }
        return [$page, $limit, ($page - 1) * $limit];
    }

    public static function requireParam(array $params, string $key, string $label, bool $isInt = false): void
    {
        if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key]) || trim((string) $params[$key]) === '') {
            self::fail($label . '不能为空', ApiCode::INVALID_PARAM->value);
        }
        if ($isInt && intval($params[$key]) <= 0) {
            self::fail($label . '无效', ApiCode::INVALID_PARAM->value);
        }
    }

    private static function allowedHosts(array $conf): array
    {
        $raw = trim((string) ($conf['api_referer'] ?? ''));
        if ($raw === '') {
            return [];
        }
        $hosts = [];
        foreach (explode('|', $raw) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            if (strpos($entry, '://') !== false) {
                $host = parse_url($entry, PHP_URL_HOST);
                if (is_string($host) && $host !== '') {
                    $entry = $host;
                }
            }
            $entry = strtolower(rtrim($entry, '/'));
            if ($entry !== '') {
                $hosts[$entry] = true;
            }
        }
        return array_keys($hosts);
    }

    private static function extractHost(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $host = parse_url($value, PHP_URL_HOST);
        return is_string($host) ? strtolower($host) : '';
    }

    public static function isModuleEnabled(array $conf, string $module): bool
    {
        $key = 'api_module_' . $module;
        if (!array_key_exists($key, $conf)) {
            return true;
        }
        $value = trim((string) $conf[$key]);
        return $value === '' || $value === '1';
    }

    public static function publicUser(array $user): array
    {
        return [
            'uid' => intval($user['uid']),
            'username' => (string) $user['username'],
            'nickname' => (string) ($user['nickname'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'level' => intval($user['level'] ?? 0),
        ];
    }

    public static function requireUserSystemEnabled(array $conf): void
    {
        if (empty($conf['userlogin']) || (string) $conf['userlogin'] !== '1') {
            self::fail('未开启用户系统', ApiCode::ERROR->value);
        }
    }

    public static function resolveUsername(ConnectionInterface $db, int $uid, array $userrow = []): string
    {
        $name = trim((string) ($userrow['username'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        return (string) $db->getColumn('SELECT username FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
    }

    public static function qrUrl(string $path, string $base): ?string
    {
        if ($path === '') {
            return null;
        }
        return preg_match('#^https?://#i', $path) === 1 ? $path : $base . ltrim($path, '/');
    }
}
