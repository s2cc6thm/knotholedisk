<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use RainbowDrive\Core\App;
use RainbowDrive\Http\Request;
use RainbowDrive\Security\HumanVerify;
use RainbowDrive\Security\VerifyConfig;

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
        $session = App::session();
        $token = $session->get(self::CSRF_SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set(self::CSRF_SESSION_KEY, $token);
        }
        return $token;
    }

    public static function csrfVerify(?string $token = null): bool
    {
        if ($token === null) {
            $token = self::requestCsrfToken();
        }
        if ($token === '') {
            return false;
        }
        $stored = App::session()->get(self::CSRF_SESSION_KEY);
        return is_string($stored) && $stored !== '' && hash_equals($stored, $token);
    }

    private static function requestCsrfToken(): string
    {
        $request = App::hasRequest() ? App::request() : Request::capture(App::session(), '', '/');
        $token = $request->postString('csrf_token');
        if ($token !== '') {
            return $token;
        }
        return $request->header('X-CSRF-Token');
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
