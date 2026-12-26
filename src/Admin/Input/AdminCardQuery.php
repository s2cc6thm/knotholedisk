<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminCardQuery
{
    use RequestValues;

    public function __construct(
        public readonly string $kw,
        public readonly int $status,
        public readonly string $type,
        public readonly int $page
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            kw: self::queryStringValue($request, 'kw'),
            status: $request->hasQuery('status') ? self::queryIntValue($request, 'status', -1) : -1,
            type: is_scalar($request->query('type')) ? (string) $request->query('type') : '',
            page: $request->hasQuery('page') ? self::queryIntValue($request, 'page', 1) : 1
        );
    }
}
