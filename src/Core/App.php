<?php

declare(strict_types=1);

/* 请求级运行时上下文容器，仅在应用启动与入口层使用，领域服务通过构造器显式注入依赖。 */

namespace RainbowDrive\Core;

use RuntimeException;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Http\Request;
use RainbowDrive\Storage\StorageInterface;

final class App
{
    private static ?ConnectionInterface $db = null;
    /** @var array<string, mixed> */
    private static array $dbConfig = [];
    /** @var array<string, mixed> */
    private static array $conf = [];
    private static ?StorageInterface $stor = null;
    private static ?SessionStoreInterface $session = null;
    private static string $clientIp = '';
    private static string $siteUrl = '/';
    private static string $passwordHash = '!@#%!s!0';
    private static ?Request $request = null;

    public static function setDb(?ConnectionInterface $db): void
    {
        self::$db = $db;
    }

    public static function db(): ConnectionInterface
    {
        if (self::$db === null) {
            throw new RuntimeException('Database connection is not initialized.');
        }
        return self::$db;
    }

    public static function hasDb(): bool
    {
        return self::$db !== null;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function setDbConfig(array $config): void
    {
        self::$dbConfig = $config;
    }

    /**
     * @return array<string, mixed>
     */
    public static function dbConfig(): array
    {
        return self::$dbConfig;
    }

    /**
     * @param array<string, mixed> $conf
     */
    public static function setConf(array $conf): void
    {
        self::$conf = $conf;
    }

    /**
     * @return array<string, mixed>
     */
    public static function conf(): array
    {
        return self::$conf;
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, self::$conf) ? self::$conf[$key] : $default;
    }

    public static function setSettingValue(string $key, mixed $value): void
    {
        self::$conf[$key] = $value;
    }

    public static function setStor(?StorageInterface $stor): void
    {
        self::$stor = $stor;
    }

    public static function stor(): StorageInterface
    {
        if (self::$stor === null) {
            throw new RuntimeException('Storage driver is not initialized.');
        }
        return self::$stor;
    }

    public static function hasStor(): bool
    {
        return self::$stor !== null;
    }

    public static function setSession(?SessionStoreInterface $session): void
    {
        self::$session = $session;
    }

    public static function session(): SessionStoreInterface
    {
        if (self::$session === null) {
            self::$session = new NativeSessionStore();
        }
        return self::$session;
    }

    public static function setClientIp(string $ip): void
    {
        self::$clientIp = $ip;
    }

    public static function clientIp(): string
    {
        return self::$clientIp;
    }

    public static function setSiteUrl(string $url): void
    {
        self::$siteUrl = $url;
    }

    public static function siteUrl(): string
    {
        return self::$siteUrl;
    }

    public static function setPasswordHash(string $hash): void
    {
        self::$passwordHash = $hash;
    }

    public static function passwordHash(): string
    {
        return self::$passwordHash;
    }

    public static function setRequest(?Request $request): void
    {
        self::$request = $request;
    }

    public static function hasRequest(): bool
    {
        return self::$request !== null;
    }

    public static function request(): Request
    {
        if (self::$request === null) {
            throw new RuntimeException('HTTP request is not initialized.');
        }
        return self::$request;
    }

    public static function reset(): void
    {
        self::$db = null;
        self::$dbConfig = [];
        self::$conf = [];
        self::$stor = null;
        self::$session = null;
        self::$clientIp = '';
        self::$siteUrl = '/';
        self::$passwordHash = '!@#%!s!0';
        self::$request = null;
    }
}
