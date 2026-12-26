<?php

declare(strict_types=1);

namespace KnotholeDisk\Core;

final class Logger
{
    public static function log(string $level, string $message, array $context = []): void
    {
        $path = self::dailyPath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $line = '[' . date('Y-m-d H:i:s') . '] [' . strtoupper($level) . '] ' . $message;
        if ($context) {
            $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        @file_put_contents($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    public static function critical(string $message, array $context = []): void
    {
        self::log('critical', $message, $context);
    }

    public static function dailyPath(): string
    {
        $root = defined('ROOT') ? ROOT : dirname(__DIR__, 2) . '/';
        return $root . 'storage/logs/app-' . date('Y-m-d') . '.log';
    }
}
