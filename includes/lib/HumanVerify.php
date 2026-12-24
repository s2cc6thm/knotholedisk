<?php

namespace lib;

class HumanVerify
{
    private const PROVIDERS = ['off', 'dingxiang', 'geetest', 'turnstile'];
    private const DEFAULT_DINGXIANG_API_SERVER = 'https://cap.dingxiang-inc.com';
    private const GEETEST_VALIDATE_URL = 'https://gcaptcha4.geetest.com/validate';
    private const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private static function conf(string $key, string $default = ''): string
    {
        global $conf;
        return trim((string)($conf[$key] ?? $default));
    }

    public static function provider(): string
    {
        $provider = self::conf('verify_provider');
        if (in_array($provider, self::PROVIDERS, true)) {
            return $provider;
        }
        if (self::conf('turnstile_enabled') !== '' && self::conf('turnstile_enabled') !== '0'
            && self::conf('turnstile_sitekey') !== '' && self::conf('turnstile_secretkey') !== '') {
            return 'turnstile';
        }
        return 'off';
    }

    public static function isConfigured(string $provider): bool
    {
        if ($provider === 'turnstile') {
            return self::conf('turnstile_sitekey') !== '' && self::conf('turnstile_secretkey') !== '';
        }
        if ($provider === 'geetest') {
            return self::conf('geetest_captcha_id') !== '' && self::conf('geetest_captcha_key') !== '';
        }
        if ($provider === 'dingxiang') {
            return self::conf('dingxiang_app_id') !== '' && self::conf('dingxiang_app_secret') !== '';
        }
        return false;
    }

    public static function isEnabled(): bool
    {
        $provider = self::provider();
        return $provider !== 'off' && self::isConfigured($provider);
    }

    public static function clientConfig(): array
    {
        $provider = self::provider();
        $enabled = $provider !== 'off' && self::isConfigured($provider);
        if (!$enabled) {
            return ['enabled' => false, 'provider' => 'off'];
        }
        $config = ['enabled' => true, 'provider' => $provider];
        if ($provider === 'turnstile') {
            $config['sitekey'] = self::conf('turnstile_sitekey');
        } elseif ($provider === 'geetest') {
            $config['captcha_id'] = self::conf('geetest_captcha_id');
        } elseif ($provider === 'dingxiang') {
            $config['app_id'] = self::conf('dingxiang_app_id');
            $config['api_server'] = self::dingxiangApiServer();
        }
        return $config;
    }

    public static function verify($payload, string $action = ''): bool
    {
        if (!self::isEnabled()) {
            return true;
        }
        $provider = self::provider();
        $data = self::normalizePayload($payload);
        if ($data === null) {
            return false;
        }
        if (isset($data['provider']) && is_string($data['provider']) && $data['provider'] !== ''
            && $data['provider'] !== $provider) {
            return false;
        }
        if ($provider === 'turnstile') {
            $token = isset($data['token']) ? (string)$data['token'] : (isset($data['turnstile_token']) ? (string)$data['turnstile_token'] : '');
            return self::verifyTurnstile($token, $action);
        }
        if ($provider === 'geetest') {
            return self::verifyGeetest($data);
        }
        if ($provider === 'dingxiang') {
            $token = isset($data['token']) ? (string)$data['token'] : '';
            return self::verifyDingxiang($token);
        }
        return false;
    }

    private static function normalizePayload($payload): ?array
    {
        if (is_array($payload)) {
            return $payload;
        }
        $raw = trim((string)$payload);
        if ($raw === '' || strlen($raw) > 8192) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        return ['token' => $raw];
    }

    private static function dingxiangApiServer(): string
    {
        $server = self::conf('dingxiang_api_server');
        if ($server === '') {
            return self::DEFAULT_DINGXIANG_API_SERVER;
        }
        return rtrim($server, '/');
    }

    private static function verifyTurnstile(string $token, string $action): bool
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }
        $payload = [
            'secret' => self::conf('turnstile_secretkey'),
            'response' => $token,
        ];
        if (function_exists('real_ip') && !empty($_SERVER['REMOTE_ADDR'])) {
            $clientIp = real_ip();
            if ($clientIp !== '') {
                $payload['remoteip'] = $clientIp;
            }
        }
        $body = self::httpRequest(self::TURNSTILE_VERIFY_URL, $payload);
        if ($body === null) {
            return false;
        }
        $result = json_decode($body, true);
        if (!is_array($result) || empty($result['success'])) {
            return false;
        }
        if ($action !== '' && isset($result['action']) && $result['action'] !== ''
            && (string)$result['action'] !== $action) {
            return false;
        }
        return true;
    }

    private static function verifyGeetest(array $data): bool
    {
        $lotNumber = isset($data['lot_number']) ? trim((string)$data['lot_number']) : '';
        $captchaOutput = isset($data['captcha_output']) ? trim((string)$data['captcha_output']) : '';
        $passToken = isset($data['pass_token']) ? trim((string)$data['pass_token']) : '';
        $genTime = isset($data['gen_time']) ? trim((string)$data['gen_time']) : '';
        if ($lotNumber === '' || $captchaOutput === '' || $passToken === '' || $genTime === '') {
            return false;
        }
        if (!preg_match('/^\d+$/', $genTime)) {
            return false;
        }
        $captchaId = self::conf('geetest_captcha_id');
        $captchaKey = self::conf('geetest_captcha_key');
        if ($captchaId === '' || $captchaKey === '') {
            return false;
        }
        $signToken = hash_hmac('sha256', $lotNumber, $captchaKey);
        $url = self::GEETEST_VALIDATE_URL . '?captcha_id=' . rawurlencode($captchaId);
        $body = self::httpRequest($url, [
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
        $status = (string)($result['status'] ?? '');
        $verificationResult = (string)($result['result'] ?? '');
        $reason = strtolower(trim((string)($result['reason'] ?? '')));
        return $status === 'success' && $verificationResult === 'success' && $reason !== 'bypass status';
    }

    private static function verifyDingxiang(string $token): bool
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 4096) {
            return false;
        }
        $parts = explode(':', $token);
        $plainToken = trim((string)($parts[0] ?? ''));
        $constId = count($parts) === 2 ? trim((string)$parts[1]) : '';
        if ($plainToken === '' || stripos($plainToken, 'sl') === 0) {
            return false;
        }
        $appId = self::conf('dingxiang_app_id');
        $appSecret = self::conf('dingxiang_app_secret');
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
        $url = self::dingxiangApiServer() . '/api/tokenVerify?' . $query;
        $body = self::httpRequest($url, null);
        if ($body === null) {
            return false;
        }
        $result = json_decode($body, true);
        if (!is_array($result)) {
            return false;
        }
        return !empty($result['success']);
    }

    private static function httpRequest(string $url, ?array $postFields = null): ?string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $caBundle = self::caBundlePath();
        if ($caBundle !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }
        curl_setopt($ch, CURLOPT_USERAGENT, 'CloudDisk-HumanVerify/1.0');
        if ($postFields !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        }
        $response = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($response === false || $errno !== 0) {
            return null;
        }
        return (string)$response;
    }

    private static function caBundlePath(): string
    {
        $configured = trim((string)ini_get('curl.cainfo'));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }
        $configured = trim((string)ini_get('openssl.cafile'));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }
        foreach ([
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
            '/usr/local/etc/openssl/cert.pem',
            'C:/Program Files/Git/usr/ssl/certs/ca-bundle.crt',
            'C:/Program Files/Git/mingw64/ssl/certs/ca-bundle.crt',
            'C:/Program Files (x86)/Git/usr/ssl/certs/ca-bundle.crt',
        ] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return '';
    }
}
