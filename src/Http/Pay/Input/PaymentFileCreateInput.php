<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class PaymentFileCreateInput
{
    use RequestValues;

    public function __construct(
        public readonly string $hash,
        public readonly string $choice,
        public readonly string $csrfToken
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            hash: self::postTrimmed($request, 'hash'),
            choice: self::postTrimmed($request, 'choice'),
            csrfToken: self::csrfToken($request)
        );
    }
}
