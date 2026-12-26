<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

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
