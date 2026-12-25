<?php

declare(strict_types=1);

/* 全局错误与异常处理器：统一处理 UnauthenticatedException HTTP 响应，并对生产环境隐藏敏感堆栈。 */

namespace RainbowDrive\Core;

use Throwable;
use RainbowDrive\Http\HttpException;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\StatusPage;

final class ErrorHandler
{
    public static function register(bool $debug): void
    {
        $logDir = dirname(self::phpErrorLogPath());
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        error_reporting(E_ALL);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', self::phpErrorLogPath());

        if (!$debug) {
            set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
                if (!(error_reporting() & $severity)) {
                    return false;
                }
                Logger::error($message, ['severity' => $severity, 'file' => $file, 'line' => $line]);
                return true;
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

        set_exception_handler(static function (Throwable $e) use ($debug): void {
            if ($e instanceof UnauthenticatedException) {
                self::handleUnauthenticated($e);
                return;
            }
            if ($e instanceof HttpException) {
                self::handleHttpException($e);
                return;
            }
            Logger::critical($e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            Response::text(
                $debug ? 'Application error: ' . $e->getMessage() : '服务暂时不可用，请稍后重试。',
                500
            )->send();
        });
    }

    private static function handleHttpException(HttpException $e): void
    {
        $isJson = self::requestAcceptsJson();
        if ($isJson) {
            Response::json(['code' => $e->status, 'msg' => $e->getMessage()], $e->status)->send();
        }
        $page = $e->page !== [] ? $e->page : [
            'code' => $e->status,
            'badge' => (string) $e->status,
            'title' => $e->getMessage(),
            'message' => $e->getMessage(),
        ];
        StatusPage::response($page)->send();
    }

    private static function handleUnauthenticated(UnauthenticatedException $e): void
    {
        if (self::requestAcceptsJson()) {
            Response::json(['code' => $e->getCode(), 'msg' => $e->getMessage()], $e->httpStatus())->send();
        }
        Response::redirect($e->loginUrl())->send();
    }

    private static function requestAcceptsJson(): bool
    {
        if (App::hasRequest()) {
            return App::request()->acceptsJson();
        }
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    }

    private static function phpErrorLogPath(): string
    {
        return dirname(Logger::dailyPath()) . '/php-' . date('Y-m-d') . '.log';
    }
}
