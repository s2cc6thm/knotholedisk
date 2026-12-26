<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Request;

final class AdminSettingsInput
{
    public function __construct(
        public readonly array $values,
        public readonly ?string $greenLabelPorn,
        public readonly ?string $greenLabelTerrorism,
        public readonly ?string $siteIcon,
        public readonly ?string $adminQq,
        public readonly ?string $verifyProvider,
        public readonly ?string $turnstileSitekey,
        public readonly ?string $turnstileSecretkey,
        public readonly ?string $geetestCaptchaId,
        public readonly ?string $geetestCaptchaKey,
        public readonly ?string $dingxiangAppId,
        public readonly ?string $dingxiangAppSecret,
        public readonly ?string $dingxiangApiServer,
        public readonly ?string $messageRateLimit,
        public readonly ?string $ipType,
        public readonly ?string $trustedProxyIps
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $values = [];
        foreach ($request->post as $key => $value) {
            if ($key === 'csrf_token') {
                continue;
            }
            if ($key === 'green_label_porn' || $key === 'green_label_terrorism') {
                if (is_array($value)) {
                    $joined = [];
                    foreach ($value as $item) {
                        if (is_scalar($item)) {
                            $joined[] = (string) $item;
                        }
                    }
                    $values[$key] = implode(',', $joined);
                } elseif (is_scalar($value)) {
                    $values[$key] = (string) $value;
                }
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $values[$key] = $value;
            }
        }
        return new self(
            values: $values,
            greenLabelPorn: self::optionalString($values, 'green_label_porn'),
            greenLabelTerrorism: self::optionalString($values, 'green_label_terrorism'),
            siteIcon: self::optionalString($values, 'site_icon'),
            adminQq: self::optionalString($values, 'admin_qq'),
            verifyProvider: self::optionalString($values, 'verify_provider'),
            turnstileSitekey: self::optionalString($values, 'turnstile_sitekey'),
            turnstileSecretkey: self::optionalString($values, 'turnstile_secretkey'),
            geetestCaptchaId: self::optionalString($values, 'geetest_captcha_id'),
            geetestCaptchaKey: self::optionalString($values, 'geetest_captcha_key'),
            dingxiangAppId: self::optionalString($values, 'dingxiang_app_id'),
            dingxiangAppSecret: self::optionalString($values, 'dingxiang_app_secret'),
            dingxiangApiServer: self::optionalString($values, 'dingxiang_api_server'),
            messageRateLimit: self::optionalString($values, 'message_rate_limit'),
            ipType: self::optionalString($values, 'ip_type'),
            trustedProxyIps: self::optionalString($values, 'trusted_proxy_ips')
        );
    }

    private static function optionalString(array $values, string $key): ?string
    {
        if (!array_key_exists($key, $values)) {
            return null;
        }
        $value = $values[$key];
        return is_scalar($value) ? (string) $value : '';
    }
}
