<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Input;

use KnotholeDisk\Http\Request;

trait RequestValues
{
    private static function postString(Request $request, string $key, string $default = ''): string
    {
        $value = $request->post($key);
        return is_scalar($value) ? (string) $value : $default;
    }

    private static function postTrimmed(Request $request, string $key, string $default = ''): string
    {
        $value = $request->post($key);
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    private static function postInt(Request $request, string $key, int $default = 0): int
    {
        $value = $request->post($key);
        return is_scalar($value) ? (int) $value : $default;
    }

    private static function postFloat(Request $request, string $key, float $default = 0.0): float
    {
        $value = $request->post($key);
        return is_scalar($value) ? (float) $value : $default;
    }

    private static function queryStringValue(Request $request, string $key, string $default = ''): string
    {
        $value = $request->query($key);
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    private static function queryIntValue(Request $request, string $key, int $default = 0): int
    {
        $value = $request->query($key);
        return is_scalar($value) ? (int) $value : $default;
    }

    private static function humanVerifyPayload(Request $request): string
    {
        $payload = $request->post('verify_payload');
        if (is_scalar($payload) && (string) $payload !== '') {
            return (string) $payload;
        }
        return '';
    }
}
