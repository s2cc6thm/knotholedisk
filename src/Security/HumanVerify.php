<?php

declare(strict_types=1);

namespace KnotholeDisk\Security;

use KnotholeDisk\Support\Http;

class HumanVerify
{
    private const GEETEST_VALIDATE_URL = 'https://gcaptcha4.geetest.com/validate';
    private const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private static array $customVerifiers = [];
    private static array $customClientConfigBuilders = [];

    public function __construct(
        private VerifyConfig $config,
        private ?string $clientIp = null
    ) {
    }

    public static function registerVerifier(string $provider, \Closure $verifier, ?\Closure $clientConfigBuilder = null): void
    {
        $normalized = self::normalizeProvider($provider);
        if ($normalized === '') {
            throw new \InvalidArgumentException('验证器提供商名称不能为空');
        }
        self::$customVerifiers[$normalized] = $verifier;
        if ($clientConfigBuilder !== null) {
            self::$customClientConfigBuilders[$normalized] = $clientConfigBuilder;
        } else {
            unset(self::$customClientConfigBuilders[$normalized]);
        }
    }

    public static function unregisterVerifier(string $provider): void
    {
        $normalized = self::normalizeProvider($provider);
        unset(self::$customVerifiers[$normalized], self::$customClientConfigBuilders[$normalized]);
    }

    public static function resetCustomVerifiers(): void
    {
        self::$customVerifiers = [];
        self::$customClientConfigBuilders = [];
    }

    public static function hasCustomVerifier(string $provider): bool
    {
        $normalized = self::normalizeProvider($provider);
        return isset(self::$customVerifiers[$normalized]);
    }

    public static function verifyWithProvider(string $provider, mixed $payload, string $action = '', ?string $clientIp = null): bool
    {
        return self::invokeVerifier(self::normalizeProvider($provider), $payload, $action, $clientIp, null);
    }

    public function provider(): string
    {
        return $this->customProviderName() ?? $this->config->provider()->value;
    }

    public function isConfigured(string $provider): bool
    {
        if (self::hasCustomVerifier($provider)) {
            return true;
        }
        $resolved = VerifyProvider::tryFrom($provider);
        return $resolved !== null && $this->config->isConfigured($resolved);
    }

    public function isEnabled(): bool
    {
        return $this->customProviderName() !== null || $this->config->isEnabled();
    }

    public function clientConfig(): array
    {
        $custom = $this->customProviderName();
        if ($custom === null) {
            return $this->config->clientConfig();
        }
        $config = ['enabled' => true, 'provider' => $custom];
        $builder = self::$customClientConfigBuilders[$custom] ?? null;
        if ($builder instanceof \Closure) {
            $extra = $builder($this->config, $this);
            if (is_array($extra)) {
                $config = array_merge($config, $extra);
                $config['enabled'] = true;
                $config['provider'] = $custom;
            }
        }
        return $config;
    }

    public function verify(mixed $payload, string $action = ''): bool
    {
        $custom = $this->customProviderName();
        if ($custom !== null) {
            return self::invokeVerifier($custom, $payload, $action, $this->clientIp, $this);
        }
        if (!$this->isEnabled()) {
            return true;
        }
        $provider = $this->config->provider();
        $data = self::normalizePayload($payload);
        if ($data === null) {
            return false;
        }
        if (
            isset($data['provider'])
            && is_string($data['provider'])
            && $data['provider'] !== ''
            && $data['provider'] !== $provider->value
        ) {
            return false;
        }
        if ($provider === VerifyProvider::TURNSTILE) {
            $token = isset($data['token']) ? (string) $data['token'] : '';
            return $this->verifyTurnstile($token, $action);
        }
        if ($provider === VerifyProvider::GEETEST) {
            return $this->verifyGeetest($data);
        }
        if ($provider === VerifyProvider::DINGXIANG) {
            $token = isset($data['token']) ? (string) $data['token'] : '';
            return $this->verifyDingxiang($token);
        }
        return false;
    }

    private function customProviderName(): ?string
    {
        $raw = self::normalizeProvider($this->config->rawProvider);
        if ($raw !== '' && isset(self::$customVerifiers[$raw])) {
            return $raw;
        }
        return null;
    }

    private static function invokeVerifier(string $provider, mixed $payload, string $action, ?string $clientIp, ?self $instance): bool
    {
        $verifier = self::$customVerifiers[$provider] ?? null;
        if (!$verifier instanceof \Closure) {
            return false;
        }
        try {
            return (bool) $verifier($payload, $action, $clientIp, $instance);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function normalizeProvider(string $provider): string
    {
        return strtolower(trim($provider));
    }

    private static function normalizePayload(mixed $payload): ?array
    {
        if (is_array($payload)) {
            return $payload;
        }
        if (!is_string($payload) && !is_int($payload) && !is_float($payload)) {
            return null;
        }
        $raw = trim((string) $payload);
        if ($raw === '' || strlen($raw) > 8192) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        return ['token' => $raw];
    }

    private function verifyTurnstile(string $token, string $action): bool
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }
        $payload = [
            'secret' => $this->config->turnstileSecretkey,
            'response' => $token,
        ];
        $clientIp = $this->clientIp ?? Http::realIp();
        if ($clientIp !== '' && $clientIp !== '0.0.0.0') {
            $payload['remoteip'] = $clientIp;
        }
        $body = VerifyTransport::request(self::TURNSTILE_VERIFY_URL, $payload);
        if ($body === null) {
            return false;
        }
        $result = json_decode($body, true);
        if (!is_array($result) || empty($result['success'])) {
            return false;
        }
        if (
            $action !== ''
            && isset($result['action'])
            && $result['action'] !== ''
            && (string) $result['action'] !== $action
        ) {
            return false;
        }
        return true;
    }

    private function verifyGeetest(array $data): bool
    {
        $lotNumber = isset($data['lot_number']) ? trim((string) $data['lot_number']) : '';
        $captchaOutput = isset($data['captcha_output']) ? trim((string) $data['captcha_output']) : '';
        $passToken = isset($data['pass_token']) ? trim((string) $data['pass_token']) : '';
        $genTime = isset($data['gen_time']) ? trim((string) $data['gen_time']) : '';
        if ($lotNumber === '' || $captchaOutput === '' || $passToken === '' || $genTime === '') {
            return false;
        }
        if (preg_match('/^\d+$/', $genTime) !== 1) {
            return false;
        }
        $captchaId = $this->config->geetestCaptchaId;
        $captchaKey = $this->config->geetestCaptchaKey;
        if ($captchaId === '' || $captchaKey === '') {
            return false;
        }
        $signToken = hash_hmac('sha256', $lotNumber, $captchaKey);
        $url = self::GEETEST_VALIDATE_URL . '?captcha_id=' . rawurlencode($captchaId);
        $body = VerifyTransport::request($url, [
            'lot_number' => $lotNumber,
            'captcha_output' => $captchaOutput,
            'pass_token' => $passToken,
            'gen_time' => $genTime,
            'sign_token' => $signToken,
        ]);
        if ($body === null) {
            return false;
        }
        $result = json_decode($body, true);
        if (!is_array($result)) {
            return false;
        }
        $status = (string) ($result['status'] ?? '');
        $verificationResult = (string) ($result['result'] ?? '');
        $reason = strtolower(trim((string) ($result['reason'] ?? '')));
        return $status === 'success' && $verificationResult === 'success' && $reason !== 'bypass status';
    }

    private function verifyDingxiang(string $token): bool
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 4096) {
            return false;
        }
        $parts = explode(':', $token);
        $plainToken = trim($parts[0]);
        $constId = count($parts) === 2 ? trim((string) $parts[1]) : '';
        if ($plainToken === '' || stripos($plainToken, 'sl') === 0) {
            return false;
        }
        $appId = $this->config->dingxiangAppId;
        $appSecret = $this->config->dingxiangAppSecret;
        if ($appId === '' || $appSecret === '') {
            return false;
        }
        $sign = md5($appSecret . $plainToken . $appSecret);
        $query = http_build_query([
            'appKey' => $appId,
            'constId' => $constId,
            'token' => $plainToken,
            'sign' => $sign,
        ]);
        $url = $this->config->apiServer() . '/api/tokenVerify?' . $query;
        $body = VerifyTransport::request($url, null);
        if ($body === null) {
            return false;
        }
        $result = json_decode($body, true);
        if (!is_array($result)) {
            return false;
        }
        return !empty($result['success']);
    }
}
