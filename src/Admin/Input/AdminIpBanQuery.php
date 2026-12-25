<?php

declare(strict_types=1);

namespace RainbowDrive\Admin\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class AdminIpBanQuery
{
    use RequestValues;

    public function __construct(
        public readonly string $kw,
        public readonly int $page
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            kw: self::queryStringValue($request, 'kw'),
            page: $request->hasQuery('page') ? self::queryIntValue($request, 'page', 1) : 1
        );
    }
}
