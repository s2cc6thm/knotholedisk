<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

final class BotFilter
{
    private const ALLOWED_SPIDERS = [
        'Baiduspider',
        '360Spider',
        'YisouSpider',
        'Sogou web spider',
        'Sogou inst spider',
        'Googlebot/',
        'bingbot/',
        'Bytespider',
    ];

    private const BLOCKED_REFERERS = [
        '.tr.com',
        '.wsd.com',
        '.oa.com',
        '.cm.com',
        '/membercomprehensive/',
        'www.internalrequests.org',
    ];

    private const BLOCKED_AGENTS = [
        'Alibaba.Security.Heimdall',
        'wechatdevtools/',
        'libcurl/',
        'python',
        'Go-http-client',
        'HeadlessChrome',
    ];

    private const SESSION_BLOCK_KEY = 'txprotectblock';
    private const BLOCK_COOKIE = 'ASPSESSIONIDQASBQDRC';
    private const HTTP_NOT_FOUND = 404;

    public static function guard(bool $disabled = false): void
    {
        if ($disabled || (defined('TX_PROTECT_DISABLED') && TX_PROTECT_DISABLED) || PHP_SAPI === 'cli') {
            return;
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        foreach (self::ALLOWED_SPIDERS as $spider) {
            if ($ua !== '' && str_contains($ua, $spider)) {
                return;
            }
        }

        $referer = strtolower((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        foreach (self::BLOCKED_REFERERS as $needle) {
            if ($referer !== '' && str_contains($referer, $needle)) {
                $_SESSION[self::SESSION_BLOCK_KEY] = true;
                break;
            }
        }

        if (self::isBlockedRequest($ua)) {
            if (!headers_sent()) {
                http_response_code(self::HTTP_NOT_FOUND);
            }
            exit;
        }
    }

    private static function isBlockedRequest(string $ua): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        if (!isset($_SERVER['HTTP_ACCEPT']) || $ua === '') {
            return true;
        }
        if (!empty($_SESSION[self::SESSION_BLOCK_KEY]) || isset($_COOKIE[self::BLOCK_COOKIE])) {
            return true;
        }
        if (str_contains(strtolower($ua), 'manager')) {
            return true;
        }
        if (str_contains($ua, 'ozilla') && !str_contains($ua, 'Mozilla')) {
            return true;
        }
        if ($accept === '*/*' && (str_contains($ua, 'Windows NT 6.1') || str_contains($ua, 'Windows NT 5.1'))) {
            return true;
        }
        if (str_contains($accept, 'vnd.wap.wml') && str_contains($ua, 'Windows NT 5.1')) {
            return true;
        }
        $lowerUa = strtolower($ua);
        foreach (self::BLOCKED_AGENTS as $needle) {
            if (str_contains($lowerUa, strtolower($needle))) {
                return true;
            }
        }
        return false;
    }
}
