<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

final class MessageDeleteResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $code = '',
        public readonly string $msg = '',
        public readonly ?int $rootId = null,
        public readonly ?int $uid = null
    ) {
    }

    public static function succeeded(int $rootId, ?int $uid = null): self
    {
        return new self(true, '', '', $rootId, $uid);
    }

    public static function failed(string $code, string $msg): self
    {
        return new self(false, $code, $msg);
    }
}
