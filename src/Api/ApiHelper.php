<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Http\Request;
use RainbowDrive\Http\Response;

final class ApiHelper
{
    public static function applyCors(array $conf, Request $request): ?Response
    {
        $origin = trim($request->header('Origin'));
        $referer = trim($request->header('Referer'));
        $allowed = self::allowedHosts($conf);
        if ($origin !== '') {
            $host = self::extractHost($origin);
            if ($allowed !== [] && !in_array($host, $allowed, true)) {
                return self::errorResponse(ApiCode::ERROR->value, '来源域名不在白名单中');
            }
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Max-Age: 86400');
            if ($request->method === 'OPTIONS') {
                return Response::empty(204);
            }
        } elseif ($referer !== '' && $allowed !== []) {
            $host = self::extractHost($referer);
            if (!in_array($host, $allowed, true)) {
                return self::errorResponse(ApiCode::ERROR->value, '来源域名不在白名单中');
            }
        }
        return null;
    }

    public static function errorResponse(int $code, string $msg): Response
    {
        return Response::json(['code' => $code, 'msg' => $msg, 'data' => null]);
    }

    public static function successResponse(mixed $data): Response
    {
        return Response::json(['code' => ApiCode::OK->value, 'msg' => 'ok', 'data' => $data]);
    }

    public static function readParams(Request $request): array
    {
        $params = array_merge($request->query, $request->post);
        if (str_contains(strtolower($request->header('Content-Type')), 'application/json')) {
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

    public static function fail(string $message, int $code = ApiCode::ERROR->value): never
    {
        throw new CloudApiException($message, $code);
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
