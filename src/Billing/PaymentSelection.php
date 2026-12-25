<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

final class PaymentSelection
{
    public function __construct(
        public readonly PaymentType $type,
        public readonly ?string $method
    ) {
    }
}
