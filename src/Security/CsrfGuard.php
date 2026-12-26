<?php

declare(strict_types=1);

namespace KnotholeDisk\Security;

use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Http\Request;

final class CsrfGuard
{
    private const SESSION_KEY = 'csrf_token';

    public function __construct(
        private readonly Request $request,
        private readonly SessionStoreInterface $session
    ) {
    }

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public function requestToken(): string
    {
        $token = $this->request->postString('csrf_token');
        return $token !== '' ? $token : $this->request->header('X-CSRF-Token');
    }

    public function verifyToken(?string $token = null): bool
    {
        $token ??= $this->requestToken();
        if ($token === '') {
            return false;
        }
        $stored = $this->session->get(self::SESSION_KEY);
        return is_string($stored) && $stored !== '' && hash_equals($stored, $token);
    }

    public function verifyRequest(bool $requireOrigin = true): bool
    {
        return (!$requireOrigin || $this->originMatches()) && $this->verifyToken();
    }

    private function originMatches(): bool
    {
        $host = self::normalizeHost($this->request->header('Host'));
        $origin = $this->request->header('Origin');
        if ($origin === '') {
            $origin = $this->request->header('Referer');
        }
        if ($origin === '') {
            return true;
        }
        $originHost = parse_url($origin, PHP_URL_HOST);
        return $host !== '' && is_string($originHost) && self::normalizeHost($originHost) === $host;
    }

    private static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        if (str_starts_with($host, '[')) {
            $end = strpos($host, ']');
            return $end === false ? '' : substr($host, 1, $end - 1);
        }
        $colon = strpos($host, ':');
        if ($colon !== false && strpos($host, ':', $colon + 1) === false) {
            return substr($host, 0, $colon);
        }
        return $host;
    }
}
