<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

final class MessageRateResult
{
    public function __construct(
        public readonly bool $allowed,
        public readonly string $code = '',
        public readonly string $msg = ''
    ) {
    }

    public static function allowed(): self
    {
        return new self(true);
    }

    public static function blocked(string $code, string $msg): self
    {
        return new self(false, $code, $msg);
    }
}
