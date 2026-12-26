<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

use KnotholeDisk\Core\ApiCode;

final class QuotaCheckResult
{
    public function __construct(
        public readonly int $code,
        public readonly string $message = ''
    ) {
    }

    public static function allowed(): self
    {
        return new self(ApiCode::OK->value, '');
    }

    public static function exceeded(int $code, string $message): self
    {
        return new self($code, $message);
    }

    public function isAllowed(): bool
    {
        return $this->code === ApiCode::OK->value;
    }

    public function toArray(): array
    {
        if ($this->isAllowed()) {
            return ['code' => $this->code];
        }
        return ['code' => $this->code, 'msg' => $this->message];
    }
}
