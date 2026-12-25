<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\File\FileLimits;
use RainbowDrive\Security\LoginRateLimiter;

final class WebDavAuthService
{
    private const REALM = 'Basic realm="WebDAV", charset="UTF-8"';
    private const SCOPE = 'webdav';

    public function __construct(
        private WebDavAccountRepository $accounts,
        private string $clientIp
    ) {
    }

    public function authenticate(array $server): array
    {
        $username = isset($server['PHP_AUTH_USER']) && is_string($server['PHP_AUTH_USER']) ? $server['PHP_AUTH_USER'] : '';
        $password = isset($server['PHP_AUTH_PW']) && is_string($server['PHP_AUTH_PW']) ? $server['PHP_AUTH_PW'] : '';
        if ($username === '' && !empty($server['HTTP_AUTHORIZATION'])) {
            $header = (string) $server['HTTP_AUTHORIZATION'];
            if (stripos($header, 'Basic ') === 0) {
                $decoded = base64_decode(substr($header, 6), true);
                if ($decoded !== false && str_contains($decoded, ':')) {
                    [$username, $password] = explode(':', $decoded, 2);
                }
            }
        }
        if ($username !== '' && !LoginRateLimiter::isAllowed(
            self::SCOPE,
            $this->clientIp,
            FileLimits::WEBDAV_RATE_LIMIT_ATTEMPTS,
            FileLimits::WEBDAV_RATE_LIMIT_WINDOW_SECONDS
        )) {
            header('WWW-Authenticate: ' . self::REALM);
            return ['status' => 429, 'message' => 'Too many authentication attempts'];
        }
        $account = $username === '' ? false : $this->accounts->findEnabledByUsername($username);
        if (is_array($account) && password_verify($password, (string) $account['password_hash'])) {
            LoginRateLimiter::reset(
                self::SCOPE,
                $this->clientIp,
                FileLimits::WEBDAV_RATE_LIMIT_ATTEMPTS,
                FileLimits::WEBDAV_RATE_LIMIT_WINDOW_SECONDS
            );
            return ['account' => $account];
        }
        if ($username !== '') {
            LoginRateLimiter::recordFailure(
                self::SCOPE,
                $this->clientIp,
                FileLimits::WEBDAV_RATE_LIMIT_ATTEMPTS,
                FileLimits::WEBDAV_RATE_LIMIT_WINDOW_SECONDS
            );
        }
        header('WWW-Authenticate: ' . self::REALM);
        return ['status' => 401];
    }
}
