<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use RainbowDrive\Core\App;
use RainbowDrive\Security\HumanVerify;
use RainbowDrive\Security\VerifyConfig;
use RainbowDrive\Security\VerifyProvider;

final class Security
{
    private const OPERATION_DECODE = 'DECODE';
    private const CSRF_SESSION_KEY = 'csrf_token';
    private const BCRYPT_COST = 12;
    private const AUTHCODE_KEY_PREFIX_LENGTH = 4;

    public static function authcode(string $string, string $operation = self::OPERATION_DECODE, string $key = '', int $expiry = 0): string
    {
        $ckeyLength = self::AUTHCODE_KEY_PREFIX_LENGTH;
        $key = md5($key);
        $keya = md5(substr($key, 0, 16));
        $keyb = md5(substr($key, 16, 16));
        $keyc = $operation === self::OPERATION_DECODE
            ? substr($string, 0, $ckeyLength)
            : bin2hex(random_bytes(2));
        $cryptkey = $keya . md5($keya . $keyc);
        $keyLength = strlen($cryptkey);
        $string = $operation === self::OPERATION_DECODE
            ? (string) base64_decode(substr($string, $ckeyLength), true)
            : sprintf('%010d', $expiry > 0 ? $expiry + time() : 0) . substr(md5($string . $keyb), 0, 16) . $string;
        $stringLength = strlen($string);
        $result = '';
        $box = range(0, 255);
        $rndkey = [];
        for ($i = 0; $i <= 255; $i++) {
            $rndkey[$i] = ord($cryptkey[$i % $keyLength]);
        }
        for ($j = $i = 0; $i < 256; $i++) {
            $j = ($j + $box[$i] + $rndkey[$i]) % 256;
            $tmp = $box[$i];
            $box[$i] = $box[$j];
            $box[$j] = $tmp;
        }
        for ($a = $j = $i = 0; $i < $stringLength; $i++) {
            $a = ($a + 1) % 256;
            $j = ($j + $box[$a]) % 256;
            $tmp = $box[$a];
            $box[$a] = $box[$j];
            $box[$j] = $tmp;
            $result .= chr(ord($string[$i]) ^ ($box[($box[$a] + $box[$j]) % 256]));
        }
        if ($operation === self::OPERATION_DECODE) {
            if (strlen($result) < 26) {
                return '';
            }
            $ts = (int) substr($result, 0, 10);
            $signature = substr($result, 10, 16);
            $expected = substr(md5(substr($result, 26) . $keyb), 0, 16);
            if (($ts === 0 || $ts - time() > 0) && hash_equals($expected, $signature)) {
                return substr($result, 26);
            }
            return '';
        }
        return $keyc . str_replace('=', '', base64_encode($result));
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

    public static function csrfToken(): string
    {
        if (empty($_SESSION[self::CSRF_SESSION_KEY]) || !is_string($_SESSION[self::CSRF_SESSION_KEY])) {
            $_SESSION[self::CSRF_SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::CSRF_SESSION_KEY];
    }

    public static function csrfVerify(?string $token = null): bool
    {
        if ($token === null) {
            $raw = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            $token = is_string($raw) ? $raw : '';
        }
        return isset($_SESSION[self::CSRF_SESSION_KEY])
            && is_string($_SESSION[self::CSRF_SESSION_KEY])
            && $token !== ''
            && hash_equals($_SESSION[self::CSRF_SESSION_KEY], $token);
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

    public static function humanVerifyIsConfigured(string $provider, ?array $conf = null): bool
    {
        return self::humanVerify($conf)->isConfigured($provider);
    }

    public static function humanVerifyClientConfig(?array $conf = null): array
    {
        return self::humanVerify($conf)->clientConfig();
    }

    public static function humanVerifyVerify(mixed $payload, string $action = '', ?array $conf = null): bool
    {
        return self::humanVerify($conf)->verify($payload, $action);
    }

    public static function humanVerifyReadPayload(array $source): mixed
    {
        if (isset($source['verify_payload']) && $source['verify_payload'] !== '') {
            return $source['verify_payload'];
        }
        if (isset($source['turnstile_token']) && $source['turnstile_token'] !== '') {
            return $source['turnstile_token'];
        }
        return '';
    }

    public static function turnstileEnabled(?array $conf = null): bool
    {
        return self::humanVerifyEnabled($conf) && self::humanVerifyProvider($conf) === VerifyProvider::TURNSTILE->value;
    }

    public static function turnstileSitekey(?array $conf = null): string
    {
        return VerifyConfig::fromArray($conf ?? App::conf())->turnstileSitekey;
    }

    public static function turnstileVerifyToken(string $token, string $action = '', ?array $conf = null): bool
    {
        if (!self::turnstileEnabled($conf)) {
            return true;
        }
        return self::humanVerifyVerify(['provider' => VerifyProvider::TURNSTILE->value, 'token' => $token], $action, $conf);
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
