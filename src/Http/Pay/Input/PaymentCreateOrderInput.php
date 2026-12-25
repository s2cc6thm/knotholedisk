<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class PaymentCreateOrderInput
{
    use RequestValues;

    public function __construct(
        public readonly int $productId,
        public readonly string $paymentType,
        public readonly string $paymentMethod,
        public readonly string $csrfToken
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            productId: self::postInt($request, 'product_id'),
            paymentType: self::postTrimmed($request, 'payment_type'),
            paymentMethod: self::postTrimmed($request, 'payment_method'),
            csrfToken: self::csrfToken($request)
        );
    }
}
