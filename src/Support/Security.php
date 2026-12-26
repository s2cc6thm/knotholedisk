<?php

declare(strict_types=1);

namespace KnotholeDisk\Support;

use KnotholeDisk\Core\App;
use KnotholeDisk\Security\HumanVerify;
use KnotholeDisk\Security\VerifyConfig;

final class Security
{
    private const BCRYPT_COST = 12;

    public static function encryptToken(string $plaintext, string $key, int $ttlSeconds = 0): string
    {
        try {
            $expireAt = $ttlSeconds > 0 ? time() + $ttlSeconds : 0;
            $payload = pack('N2', intdiv($expireAt, 4294967296), $expireAt % 4294967296) . $plaintext;
            $derivedKey = hash_hkdf('sha256', $key !== '' ? $key : 'kd-default-empty-key', 32, 'knotholedisk-aead-token-v1');
            $iv = random_bytes(12);
            $tag = '';
            $ciphertext = @openssl_encrypt($payload, 'aes-256-gcm', $derivedKey, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
            if (!is_string($ciphertext) || strlen($tag) !== 16) {
                return '';
            }
            return rtrim(strtr(base64_encode($iv . $tag . $ciphertext), '+/', '-_'), '=');
        } catch (\Throwable) {
            return '';
        }
    }

    public static function decryptToken(string $token, string $key): string
    {
        if ($token === '' || preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
            return '';
        }
        try {
            $encoded = strtr($token, '-_', '+/');
            $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
            $decoded = base64_decode($encoded, true);
            if (!is_string($decoded) || strlen($decoded) < 36) {
                return '';
            }
            $iv = substr($decoded, 0, 12);
            $tag = substr($decoded, 12, 16);
            $ciphertext = substr($decoded, 28);
            $derivedKey = hash_hkdf('sha256', $key !== '' ? $key : 'kd-default-empty-key', 32, 'knotholedisk-aead-token-v1');
            $payload = @openssl_decrypt($ciphertext, 'aes-256-gcm', $derivedKey, OPENSSL_RAW_DATA, $iv, $tag, '');
            if (!is_string($payload) || strlen($payload) < 8) {
                return '';
            }
            $timeParts = unpack('Nhigh/Nlow', substr($payload, 0, 8));
            if (!is_array($timeParts)) {
                return '';
            }
            $expireAt = $timeParts['high'] * 4294967296 + $timeParts['low'];
            if ($expireAt > 0 && $expireAt <= time()) {
                return '';
            }
            return substr($payload, 8);
        } catch (\Throwable) {
            return '';
        }
    }

    public static function random(int $length, int $numeric = 0): string
    {
        if ($length <= 0) {
            return '';
        }
        $alphabet = $numeric !== 0 ? '0123456789' : '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $alphabetLength = strlen($alphabet);
        $limit = 256 - (256 % $alphabetLength);
        $hash = '';
        while (strlen($hash) < $length) {
            $bytes = random_bytes($length - strlen($hash));
            $byteCount = strlen($bytes);
            for ($i = 0; $i < $byteCount && strlen($hash) < $length; $i++) {
                $value = ord($bytes[$i]);
                if ($value < $limit) {
                    $hash .= $alphabet[$value % $alphabetLength];
                }
            }
        }
        return $hash;
    }

    private static function humanVerify(?array $conf = null): HumanVerify
    {
        return new HumanVerify(VerifyConfig::fromArray($conf ?? App::conf()));
    }

    public static function humanVerifyProvider(?array $conf = null): string
    {
        return self::humanVerify($conf)->provider();
    }

    public static function humanVerifyEnabled(?array $conf = null): bool
    {
        return self::humanVerify($conf)->isEnabled();
    }

    public static function humanVerifyClientConfig(?array $conf = null): array
    {
        return self::humanVerify($conf)->clientConfig();
    }

    public static function humanVerifyVerify(mixed $payload, string $action = '', ?array $conf = null): bool
    {
        return self::humanVerify($conf)->verify($payload, $action);
    }

    public static function hashPasswordBcrypt(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_COST]);
    }

    public static function verifyPasswordBcrypt(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function isPasswordHash(string $hash): bool
    {
        foreach (['$2y$', '$2a$', '$2b$', '$argon2i$', '$argon2id$'] as $prefix) {
            if (str_starts_with($hash, $prefix)) {
                return true;
            }
        }
        return false;
    }
}
