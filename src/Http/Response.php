<?php

declare(strict_types=1);

namespace RainbowDrive\Http;

final class Response
{
    /** @var callable(): void|null */
    private $stream;

    /**
     * @param array<string, string> $headers
     * @param (callable(): void)|null $stream
     */
    private function __construct(
        private string $body,
        private int $status,
        private array $headers,
        ?callable $stream = null
    ) {
        $this->stream = $stream;
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * @param array<int|string, mixed> $payload
     */
    public static function json(array $payload, int $status = 200): self
    {
        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        return new self(
            is_string($encoded) ? $encoded : '{}',
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store']
        );
    }

    public static function jsonSuccess(array $data = [], string $message = '操作成功', int $status = 200): self
    {
        return self::json(array_merge(['code' => 0, 'msg' => $message], $data), $status);
    }

    public static function jsonError(string $message, int $code = -1, int $status = 200, array $extra = []): self
    {
        return self::json(array_merge(['code' => $code, 'msg' => $message], $extra), $status);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($text, $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function empty(int $status = 204, array $headers = []): self
    {
        return new self('', $status, $headers);
    }

    /**
     * @param array<string, string> $headers
     * @param callable(): void $writer
     */
    public static function stream(callable $writer, int $status = 200, array $headers = []): self
    {
        return new self('', $status, $headers, $writer);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): never
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        if ($this->stream !== null) {
            ($this->stream)();
        } else {
            echo $this->body;
        }
        exit;
    }
}
