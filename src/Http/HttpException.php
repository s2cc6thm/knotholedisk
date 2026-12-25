<?php

declare(strict_types=1);

namespace RainbowDrive\Http;

use RuntimeException;

final class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed> $page
     */
    private function __construct(
        public readonly int $status,
        string $message,
        public readonly array $page = []
    ) {
        parent::__construct($message, $status);
    }

    /**
     * @param array<string, mixed> $page
     */
    public static function page(int $status, array $page): self
    {
        $title = (string) ($page['title'] ?? '页面提示');
        return new self($status, $title, $page);
    }

    public static function forbidden(string $message = '无权访问'): self
    {
        return new self(403, $message, [
            'code' => 403,
            'badge' => '403',
            'tone' => 'danger',
            'icon' => 'fa-ban',
            'title' => '无权访问',
            'message' => $message,
        ]);
    }

    public static function notFound(string $message = '页面不存在'): self
    {
        return new self(404, $message, [
            'code' => 404,
            'badge' => '404',
            'tone' => 'primary',
            'icon' => 'fa-file-o',
            'title' => '页面不存在',
            'message' => $message,
        ]);
    }
}
