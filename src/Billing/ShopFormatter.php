<?php

declare(strict_types=1);

/* 商城与订单格式化工具，站点根 URL 优先取自运行时上下文 App::siteUrl()。 */

namespace RainbowDrive\Billing;

use RainbowDrive\Core\App;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\Support\Http;

final class ShopFormatter
{
    public static function baseUrl(): string
    {
        $siteUrl = App::siteUrl();
        if ($siteUrl !== '' && $siteUrl !== '/') {
            $normalized = rtrim($siteUrl, '/');
            if (preg_match('#/(user|admin|pay)$#', $normalized) === 1) {
                $normalized = (string) preg_replace('#/(user|admin|pay)$#', '', $normalized);
            }
            return rtrim($normalized, '/') . '/';
        }

        $https = Http::isHttps() ? 'https' : 'http';
        return $https . '://localhost/';
    }

    /**
     * @return array<string, string>
     */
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
