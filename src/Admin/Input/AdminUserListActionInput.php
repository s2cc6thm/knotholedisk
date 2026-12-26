<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminUserListActionInput
{
    use RequestValues;

    public function __construct(
        public readonly int $dstatus,
        public readonly string $kw,
        public readonly int $type,
        public readonly int $offset,
        public readonly int $limit
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            dstatus: self::postInt($request, 'dstatus', -1),
            kw: self::postTrimmed($request, 'kw'),
            type: self::postInt($request, 'type'),
            offset: self::postInt($request, 'offset'),
            limit: self::postInt($request, 'limit', 20)
        );
    }
}
