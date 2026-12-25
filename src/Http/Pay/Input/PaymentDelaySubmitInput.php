<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class PaymentDelaySubmitInput
{
    use RequestValues;

    public function __construct(
        public readonly string $orderNo,
        public readonly int $captcha,
        public readonly string $csrfToken
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            orderNo: self::postTrimmed($request, 'order'),
            captcha: self::postInt($request, 'captcha', -1),
            csrfToken: self::csrfToken($request)
        );
    }
}
