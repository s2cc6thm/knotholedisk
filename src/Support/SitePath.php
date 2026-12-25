<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

final class SitePath
{
    public static function currentScript(): string
    {
        return str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    }

    public static function basePath(): string
    {
        $script = self::currentScript();
        if (preg_match('#^(.*?\.php)(?:/|$)#i', $script, $match) === 1) {
            $script = $match[1];
        }
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        foreach (['/admin', '/user', '/pay', '/tour', '/install'] as $sub) {
            if (strlen($dir) >= strlen($sub) && substr($dir, -strlen($sub)) === $sub) {
                $dir = substr($dir, 0, -strlen($sub));
                break;
            }
        }
        return ($dir === '' || $dir === '.') ? '/' : $dir . '/';
    }

    public static function isUserRoute(): bool
    {
        return str_starts_with(self::currentScript(), '/user/') || str_contains(self::currentScript(), '/user/');
    }

    public static function isTourRoute(): bool
    {
        return str_contains(self::currentScript(), '/tour/');
    }

    public static function isSubRoute(): bool
    {
        return self::isUserRoute() || self::isTourRoute();
    }

    public static function assetPrefix(): string
    {
        return self::isSubRoute() ? '../assets/' : 'assets/';
    }

    public static function sitePrefix(): string
    {
        return self::isSubRoute() ? '../' : '';
    }

    public static function siteHome(): string
    {
        return self::isSubRoute() ? '../' : './';
    }

    public static function isHomePage(): bool
    {
        return !self::isSubRoute() && basename(self::currentScript(), '.php') === 'index';
    }

    public static function assetUrl(string $path): string
    {
        return self::basePath() . 'assets/' . ltrim($path, '/');
    }
}
