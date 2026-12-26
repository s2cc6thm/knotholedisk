<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

final class PaymentSubject
{
    public function __construct(
        public readonly string $type,
        public readonly string $id
    ) {
    }
}
