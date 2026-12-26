<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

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
            csrfToken: $request->postString('csrf_token')
        );
    }
}
