<?php

declare(strict_types=1);

/* 用户配额检查结果 DTO，清晰表达配额放行或超限原因。 */

namespace RainbowDrive\User;

use RainbowDrive\Core\ApiCode;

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

    /**
     * @return array{code: int, msg?: string}
     */
    public function toArray(): array
    {
        if ($this->isAllowed()) {
            return ['code' => $this->code];
        }
        return ['code' => $this->code, 'msg' => $this->message];
    }
}
