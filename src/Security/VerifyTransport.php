<?php

declare(strict_types=1);

namespace KnotholeDisk\Security;

final class VerifyTransport
{
    public static function request(string $url, ?array $postFields = null): ?string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $caBundle = self::caBundlePath();
        if ($caBundle !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }
        curl_setopt($ch, CURLOPT_USERAGENT, 'CloudDisk-HumanVerify/1.0');
        if ($postFields !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        }
        $response = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($response === false || $errno !== 0) {
            return null;
        }
        return (string) $response;
    }

    private static function caBundlePath(): string
    {
        $configured = trim((string) ini_get('curl.cainfo'));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }
        $configured = trim((string) ini_get('openssl.cafile'));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }
        foreach ([
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
            '/usr/local/etc/openssl/cert.pem',
            'C:/Program Files/Git/usr/ssl/certs/ca-bundle.crt',
            'C:/Program Files/Git/mingw64/ssl/certs/ca-bundle.crt',
            'C:/Program Files (x86)/Git/usr/ssl/certs/ca-bundle.crt',
        ] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return '';
    }
}
