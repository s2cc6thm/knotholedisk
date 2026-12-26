<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

use KnotholeDisk\Core\ApiCode;

final class OperationResult
{
    public function __construct(
        public readonly int $code,
        public readonly string $msg
    ) {
    }

    public static function ok(string $msg): self
    {
        return new self(ApiCode::OK->value, $msg);
    }

    public static function failed(string $msg, int $code = 0): self
    {
        return new self($code !== 0 ? $code : ApiCode::ERROR->value, $msg);
    }

    public function isOk(): bool
    {
        return $this->code === ApiCode::OK->value;
    }
}
