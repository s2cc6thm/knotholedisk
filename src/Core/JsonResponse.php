<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

final class JsonResponse
{
    public static function send(array $payload, int $status = 200): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function success(array $data = [], string $msg = '操作成功'): void
    {
        self::send(array_merge(['code' => 0, 'msg' => $msg], $data));
    }

    public static function error(string $msg, int $code = -1, int $status = 200, array $extra = []): void
    {
        self::send(array_merge(['code' => $code, 'msg' => $msg], $extra), $status);
    }
}
