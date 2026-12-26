<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

final class PaymentSelection
{
    public function __construct(
        public readonly PaymentType $type,
        public readonly ?string $method
    ) {
    }
}
