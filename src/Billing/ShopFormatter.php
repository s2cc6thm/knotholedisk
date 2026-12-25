<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use RainbowDrive\File\FileFormatter;
use RainbowDrive\Support\Http;

final class ShopFormatter
{
    public static function baseUrl(): string
    {
        $https = Http::isHttps() ? 'https' : 'http';
        $path = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
        if (preg_match('#/(user|admin|pay)$#', rtrim($path, '/'))) {
            $path = str_replace('\\', '/', dirname($path));
        }
        $path = rtrim($path, '/');
        if ($path === '.') {
            $path = '';
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $https . '://' . $host . $path . '/';
    }

    public static function paymentLabels(): array
    {
        return [
            'alipay' => '支付宝',
            'wxpay' => '微信支付',
            'qqpay' => 'QQ支付',
        ];
    }

    public static function orderStatusLabel(string $status): string
    {
        return OrderStatus::labelFor($status);
    }

    public static function quotaText(int|string $bytes): string
    {
        $value = intval($bytes);
        return $value > 0 ? FileFormatter::sizeFormat($value) : '';
    }
}
