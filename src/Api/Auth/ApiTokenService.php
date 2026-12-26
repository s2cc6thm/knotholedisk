<?php

declare(strict_types=1);

namespace KnotholeDisk\Api\Auth;

use KnotholeDisk\Api\ApiHelper;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Support\Security;
use RuntimeException;

final class ApiTokenService
{
    private const TOKEN_TTL = 2592000;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $systemKey
    ) {
    }

    public function issue(array $user): array
    {
        if ($this->systemKey === '' || $this->passwordHash() === '') {
            throw new RuntimeException('API token signing keys are not configured.');
        }
        $expire = time() + self::TOKEN_TTL;
        $sid = $this->userSignature((string) $user['username'], (string) $user['password']);
        $token = Security::encryptToken(intval($user['uid']) . "\t" . $sid . "\t" . $expire, $this->systemKey, self::TOKEN_TTL);
        return ['token' => $token, 'expires_at' => $expire, 'expires_in' => self::TOKEN_TTL];
    }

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
        if ($this->systemKey === '' || $this->passwordHash() === '') {
            ApiHelper::fail('API 令牌服务尚未配置签名密钥', ApiCode::UNAUTHORIZED->value);
        }
        $decoded = Security::decryptToken($token, $this->systemKey);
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
        $user = $this->db->getRow('SELECT * FROM kd_user WHERE uid=:uid LIMIT 1', [':uid' => $tokenUid]);
        if (!is_array($user)) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $expected = $this->userSignature((string) $user['username'], (string) $user['password']);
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
        return (string) ($this->conf['syskey'] ?? '');
    }

    private function userSignature(string $username, string $password): string
    {
        return hash_hmac('sha256', $username . "\t" . $password, $this->passwordHash());
    }
}
