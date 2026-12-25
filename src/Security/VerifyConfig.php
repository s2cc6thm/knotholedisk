<?php

declare(strict_types=1);

namespace RainbowDrive\Security;

final class VerifyConfig
{
    public const DEFAULT_DINGXIANG_API_SERVER = 'https://cap.dingxiang-inc.com';

    public function __construct(
        public readonly string $rawProvider,
        public readonly string $turnstileEnabled,
        public readonly string $turnstileSitekey,
        public readonly string $turnstileSecretkey,
        public readonly string $geetestCaptchaId,
        public readonly string $geetestCaptchaKey,
        public readonly string $dingxiangAppId,
        public readonly string $dingxiangAppSecret,
        public readonly string $dingxiangApiServer
    ) {
    }

    public static function fromArray(array $conf): self
    {
        return new self(
            trim((string) ($conf['verify_provider'] ?? '')),
            trim((string) ($conf['turnstile_enabled'] ?? '')),
            trim((string) ($conf['turnstile_sitekey'] ?? '')),
            trim((string) ($conf['turnstile_secretkey'] ?? '')),
            trim((string) ($conf['geetest_captcha_id'] ?? '')),
            trim((string) ($conf['geetest_captcha_key'] ?? '')),
            trim((string) ($conf['dingxiang_app_id'] ?? '')),
            trim((string) ($conf['dingxiang_app_secret'] ?? '')),
            trim((string) ($conf['dingxiang_api_server'] ?? ''))
        );
    }

    public function provider(): VerifyProvider
    {
        $provider = VerifyProvider::tryFrom($this->rawProvider);
        if ($provider !== null) {
            return $provider;
        }
        if (
            $this->turnstileEnabled !== ''
            && $this->turnstileEnabled !== '0'
            && $this->turnstileSitekey !== ''
            && $this->turnstileSecretkey !== ''
        ) {
            return VerifyProvider::TURNSTILE;
        }
        return VerifyProvider::OFF;
    }

    public function isConfigured(VerifyProvider $provider): bool
    {
        return match ($provider) {
            VerifyProvider::TURNSTILE => $this->turnstileSitekey !== '' && $this->turnstileSecretkey !== '',
            VerifyProvider::GEETEST => $this->geetestCaptchaId !== '' && $this->geetestCaptchaKey !== '',
            VerifyProvider::DINGXIANG => $this->dingxiangAppId !== '' && $this->dingxiangAppSecret !== '',
            default => false,
        };
    }

    public function isEnabled(): bool
    {
        $provider = $this->provider();
        return $provider !== VerifyProvider::OFF && $this->isConfigured($provider);
    }

    public function clientConfig(): array
    {
        $provider = $this->provider();
        if ($provider === VerifyProvider::OFF || !$this->isConfigured($provider)) {
            return ['enabled' => false, 'provider' => VerifyProvider::OFF->value];
        }
        $config = ['enabled' => true, 'provider' => $provider->value];
        if ($provider === VerifyProvider::TURNSTILE) {
            $config['sitekey'] = $this->turnstileSitekey;
        } elseif ($provider === VerifyProvider::GEETEST) {
            $config['captcha_id'] = $this->geetestCaptchaId;
        } elseif ($provider === VerifyProvider::DINGXIANG) {
            $config['app_id'] = $this->dingxiangAppId;
            $config['api_server'] = $this->apiServer();
        }
        return $config;
    }

    public function apiServer(): string
    {
        if ($this->dingxiangApiServer === '') {
            return self::DEFAULT_DINGXIANG_API_SERVER;
        }
        return rtrim($this->dingxiangApiServer, '/');
    }
}
