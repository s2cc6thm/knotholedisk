<?php

declare(strict_types=1);

namespace KnotholeDisk\Http;

use KnotholeDisk\Core\SessionStoreInterface;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $scriptName,
        public readonly string $requestUri,
        public readonly string $pathInfo,
        public readonly array $query,
        public readonly array $post,
        public readonly array $files,
        public readonly array $cookies,
        public readonly array $server,
        public readonly SessionStoreInterface $session,
        public readonly string $clientIp,
        public readonly string $siteUrl,
        public readonly string $rawBody = ''
    ) {
    }

    public static function capture(SessionStoreInterface $session, string $clientIp, string $siteUrl): self
    {
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        $rawBody = str_contains($contentType, 'application/json') ? (string) file_get_contents('php://input') : '';
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
            (string) ($_SERVER['REQUEST_URI'] ?? ''),
            (string) ($_SERVER['PATH_INFO'] ?? ''),
            $_GET,
            $_POST,
            $_FILES,
            $_COOKIE,
            $_SERVER,
            $session,
            $clientIp,
            $siteUrl,
            $rawBody
        );
    }

    public function jsonBody(): array
    {
        if ($this->rawBody === '') {
            return [];
        }
        $decoded = json_decode($this->rawBody, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isAjax(): bool
    {
        return strtolower($this->header('X-Requested-With')) === 'xmlhttprequest';
    }

    public function acceptsJson(): bool
    {
        return $this->isAjax() || stripos($this->header('Accept'), 'application/json') !== false;
    }

    public function hasQuery(string $key): bool
    {
        return array_key_exists($key, $this->query);
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->query) ? $this->query[$key] : $default;
    }

    public function queryString(string $key, string $default = ''): string
    {
        return self::asString($this->query($key), $default);
    }

    public function queryInt(string $key, int $default = 0): int
    {
        return self::asInt($this->query($key), $default);
    }

    public function hasPost(string $key): bool
    {
        return array_key_exists($key, $this->post);
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->post) ? $this->post[$key] : $default;
    }

    public function postString(string $key, string $default = ''): string
    {
        return self::asString($this->post($key), $default);
    }

    public function postInt(string $key, int $default = 0): int
    {
        return self::asInt($this->post($key), $default);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }
        return $this->query($key, $default);
    }

    public function inputString(string $key, string $default = ''): string
    {
        return self::asString($this->input($key), $default);
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->server) ? $this->server[$key] : $default;
    }

    public function header(string $name, string $default = ''): string
    {
        $normalized = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $this->server[$normalized] ?? $this->server[strtoupper(str_replace('-', '_', $name))] ?? $default;
        return is_scalar($value) ? (string) $value : $default;
    }

    public function cookie(string $name): ?string
    {
        $value = $this->cookies[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function uriPathAfterScript(): string
    {
        $path = explode('?', $this->requestUri)[0];
        if ($this->scriptName !== '' && str_starts_with($path, $this->scriptName)) {
            return substr($path, strlen($this->scriptName));
        }
        return '';
    }

    private static function asString(mixed $value, string $default): string
    {
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    private static function asInt(mixed $value, int $default): int
    {
        return is_scalar($value) ? intval($value) : $default;
    }
}
