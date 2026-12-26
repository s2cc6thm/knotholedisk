<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

final class EpaySigner
{
    public static function sign(array $params, string $key): string
    {
        ksort($params);
        $text = '';
        foreach ($params as $keyName => $value) {
            if ($keyName !== 'sign' && $keyName !== 'sign_type' && $value !== '') {
                $text .= $keyName . '=' . $value . '&';
            }
        }
        return md5(rtrim($text, '&') . $key);
    }
}
