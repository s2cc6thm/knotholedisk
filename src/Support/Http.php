<?php

declare(strict_types=1);

namespace KnotholeDisk\Support;

use KnotholeDisk\Core\App;
use KnotholeDisk\Http\Request;

final class Http
{
    private const IP_TYPE_X_FORWARDED_FOR = 0;
    private const IP_TYPE_PROXY_HEADER = 1;
    private const IP_TYPE_REMOTE = 2;

    public static function getIpCity(string $ip): string|false
    {
        $url = 'https://whois.pconline.com.cn/ipJson.jsp?json=true&ip=' . rawurlencode($ip);
        $raw = self::getCurl($url);
        if ($raw === false || $raw === '') {
            return false;
        }
        $utf8 = mb_convert_encoding($raw, 'UTF-8', 'GB2312');
        $city = json_decode((string) $utf8, true);
        if (!is_array($city)) {
            return false;
        }
        $pro = (string) ($city['pro'] ?? '');
        $cityName = (string) ($city['city'] ?? '');
        $location = $cityName !== '' ? ($pro . $cityName) : $pro;
        return $location !== '' ? $location : false;
    }

    public static function realIp(?int $type = null): string
    {
        $conf = App::conf();
        if ($type === null) {
            $type = isset($conf['ip_type']) ? (int) $conf['ip_type'] : self::IP_TYPE_REMOTE;
        }
        if (!in_array($type, [self::IP_TYPE_X_FORWARDED_FOR, self::IP_TYPE_PROXY_HEADER, self::IP_TYPE_REMOTE], true)) {
            $type = self::IP_TYPE_REMOTE;
        }
        $remoteIp = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if (!filter_var($remoteIp, FILTER_VALIDATE_IP)) {
            return '';
        }
        $trustedProxies = [];
        $rawTrustedProxies = trim((string) ($conf['trusted_proxy_ips'] ?? ''));
        if ($rawTrustedProxies !== '') {
            $parts = preg_split('/[\s,;|]+/', $rawTrustedProxies);
            if (is_array($parts)) {
                foreach ($parts as $proxyIp) {
                    $proxyIp = trim($proxyIp);
                    if (filter_var($proxyIp, FILTER_VALIDATE_IP)) {
                        $trustedProxies[$proxyIp] = true;
                    }
                }
            }
        }
        if ($type === self::IP_TYPE_REMOTE || !isset($trustedProxies[$remoteIp])) {
            return $remoteIp;
        }
        if ($type === self::IP_TYPE_X_FORWARDED_FOR) {
            $chain = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']) : [];
            for ($index = count($chain) - 1; $index >= 0; $index--) {
                $candidate = trim($chain[$index]);
                if (!filter_var($candidate, FILTER_VALIDATE_IP)) {
                    continue;
                }
                if (isset($trustedProxies[$candidate])) {
                    continue;
                }
                return $candidate;
            }
            return $remoteIp;
        }
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $header) {
            $candidate = trim((string) ($_SERVER[$header] ?? ''));
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }
        return $remoteIp;
    }

    public static function checkRefererHost(?Request $request = null): bool
    {
        if ($request !== null) {
            return self::checkRefererHostValues(
                $request->header('Host'),
                $request->header('Origin'),
                $request->header('Referer')
            );
        }
        return self::checkRefererHostValues(
            (string) ($_SERVER['HTTP_HOST'] ?? ''),
            (string) ($_SERVER['HTTP_ORIGIN'] ?? ''),
            (string) ($_SERVER['HTTP_REFERER'] ?? '')
        );
    }

    private static function checkRefererHostValues(string $host, string $origin, string $referer): bool
    {
        $httpHost = self::normalizeHost($host);
        $origin = trim($origin);
        if ($origin !== '') {
            return self::hostMatches(self::originHost($origin), $httpHost);
        }
        $referer = trim($referer);
        if ($referer !== '') {
            return self::hostMatches(self::originHost($referer), $httpHost);
        }
        return true;
    }

    public static function checkIfActive(string $string): ?string
    {
        $array = explode(',', $string);
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '.php');
        if (in_array($script, $array, true)) {
            return 'active';
        }
        if (isset($_GET['m']) && in_array((string) $_GET['m'], $array, true)) {
            return 'active';
        }
        return null;
    }

    public static function isHttps(): bool
    {
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (isset($_SERVER['HTTPS']) && (strtolower((string) $_SERVER['HTTPS']) === 'on' || (string) $_SERVER['HTTPS'] === '1')) {
            return true;
        }
        if (isset($_SERVER['HTTP_X_CLIENT_SCHEME']) && strtolower((string) $_SERVER['HTTP_X_CLIENT_SCHEME']) === 'https') {
            return true;
        }
        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $proto = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
            if ($proto === 'https') {
                return true;
            }
        }
        if (isset($_SERVER['REQUEST_SCHEME']) && strtolower((string) $_SERVER['REQUEST_SCHEME']) === 'https') {
            return true;
        }
        if (isset($_SERVER['HTTP_EWS_CUSTOME_SCHEME']) && strtolower((string) $_SERVER['HTTP_EWS_CUSTOME_SCHEME']) === 'https') {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
            return true;
        }
        if (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower((string) $_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off') {
            return true;
        }
        if (!empty($_SERVER['HTTP_CF_VISITOR']) && stripos((string) $_SERVER['HTTP_CF_VISITOR'], 'https') !== false) {
            return true;
        }
        return false;
    }

    private static function getCurl(string $url): string|false
    {
        $ch = curl_init();
        if ($ch === false) {
            return false;
        }
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: */*',
            'Accept-Encoding: gzip,deflate,sdch',
            'Accept-Language: zh-CN,zh;q=0.8',
            'Connection: close',
        ]);
        curl_setopt($ch, CURLOPT_USERAGENT, 'KnotholeDisk-HttpClient/1.0');
        curl_setopt($ch, CURLOPT_ENCODING, 'gzip');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $ret = curl_exec($ch);
        curl_close($ch);
        return is_string($ret) ? $ret : false;
    }

    private static function originHost(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) ? self::normalizeHost($host) : '';
    }

    private static function hostMatches(string $originHost, string $httpHost): bool
    {
        return $httpHost !== '' && $originHost !== '' && $originHost === $httpHost;
    }

    private static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return '';
        }
        if (str_starts_with($host, '[')) {
            $end = strpos($host, ']');
            return $end === false ? '' : substr($host, 1, $end - 1);
        }
        $firstColon = strpos($host, ':');
        if ($firstColon !== false && strpos($host, ':', $firstColon + 1) === false) {
            $host = substr($host, 0, $firstColon);
        }
        return $host;
    }
}
