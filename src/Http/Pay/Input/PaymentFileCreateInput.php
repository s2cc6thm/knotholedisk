<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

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
            csrfToken: $request->postString('csrf_token')
        );
    }
}
