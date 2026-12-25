<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use Throwable;

final class ErrorHandler
{
    public static function register(bool $debug): void
    {
        $logDir = dirname(self::phpErrorLogPath());
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        if ($debug) {
            error_reporting(E_ALL);
            ini_set('display_errors', '1');
            ini_set('log_errors', '1');
            ini_set('error_log', self::phpErrorLogPath());
            set_exception_handler(static function (Throwable $e): void {
                Logger::critical($e->getMessage(), [
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                ]);
                if (!headers_sent()) {
                    http_response_code(500);
                }
                echo 'Application error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            });
            return;
        }

        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        ini_set('error_log', self::phpErrorLogPath());

        set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            Logger::error($message, ['severity' => $severity, 'file' => $file, 'line' => $line]);
            return true;
        });

        set_exception_handler(static function (Throwable $e): void {
            Logger::critical($e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/plain; charset=UTF-8');
            }
            echo '服务暂时不可用，请稍后重试。';
        });

        register_shutdown_function(static function (): void {
            $error = error_get_last();
            if (!is_array($error)) {
                return;
            }
            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
            if (in_array($error['type'], $fatalTypes, true)) {
                Logger::critical($error['message'], ['file' => $error['file'], 'line' => $error['line']]);
            }
        });
    }

    private static function phpErrorLogPath(): string
    {
        return dirname(Logger::dailyPath()) . '/php-' . date('Y-m-d') . '.log';
    }
}
