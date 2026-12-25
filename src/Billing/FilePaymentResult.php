<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use RainbowDrive\Core\ApiCode;

final class FilePaymentResult
{
    public function __construct(
        public readonly int $code,
        public readonly string $msg,
        public readonly ?FilePaymentOrderRecord $order = null
    ) {
    }

    public static function succeeded(string $msg, ?FilePaymentOrderRecord $order = null): self
    {
        return new self(ApiCode::OK->value, $msg, $order);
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
