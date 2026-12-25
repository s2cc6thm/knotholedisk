<?php

declare(strict_types=1);

/* API 会话令牌服务：负责 Bearer Token 签发、解析、签名校验与账号状态校验。 */

namespace RainbowDrive\Api\Auth;

use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Support\Security;

final class ApiTokenService
{
    private const TOKEN_TTL = 2592000;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf
    ) {
    }

    /**
     * @param array<string, mixed> $user
     * @return array{token: string, expires_at: int, expires_in: int}
     */
    public function issue(array $user): array
    {
        $expire = time() + self::TOKEN_TTL;
        $sid = md5((string) $user['username'] . (string) $user['password'] . $this->passwordHash());
        $token = Security::authcode(intval($user['uid']) . "\t" . $sid . "\t" . $expire, 'ENCODE', SYS_KEY);
        return ['token' => $token, 'expires_at' => $expire, 'expires_in' => self::TOKEN_TTL];
    }

    /**
     * @return array<string, mixed>
     */
    public function authenticate(?string $authorizationHeader = null): array
    {
        $header = trim($authorizationHeader ?? '');
        if ($header === '' || stripos($header, 'Bearer ') !== 0) {
            ApiHelper::fail('缺少 Authorization: Bearer 令牌', ApiCode::UNAUTHORIZED->value);
        }
        $token = trim(substr($header, 7));
        if ($token === '') {
            ApiHelper::fail('令牌不能为空', ApiCode::UNAUTHORIZED->value);
        }
        $decoded = Security::authcode($token, 'DECODE', SYS_KEY);
        if ($decoded === '') {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $parts = explode("\t", $decoded);
        if (count($parts) < 3) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $tokenUid = intval($parts[0]);
        $tokenSid = (string) $parts[1];
        $tokenExpire = intval($parts[2]);
        if ($tokenUid <= 0 || $tokenExpire <= time()) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $tokenUid]);
        if (!is_array($user)) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $expected = md5((string) $user['username'] . (string) $user['password'] . $this->passwordHash());
        if (!hash_equals($expected, $tokenSid)) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        if (intval($user['enable']) !== 1) {
            ApiHelper::fail('账号已被禁用', ApiCode::NO_ACTION->value);
        }
        return $user;
    }

    private function passwordHash(): string
    {
        return (string) ($this->conf['syskey'] ?? '!@#%!s!0');
    }
}
