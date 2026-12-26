<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminCardGenerateInput
{
    use RequestValues;

    public function __construct(
        public readonly int $count,
        public readonly string $type,
        public readonly int $value,
        public readonly int $days,
        public readonly int $adminUid
    ) {
    }

    public static function fromRequest(Request $request, int $adminUid = 1): self
    {
        return new self(
            count: self::postInt($request, 'count'),
            type: self::postTrimmed($request, 'type'),
            value: self::postInt($request, 'value'),
            days: self::postInt($request, 'days'),
            adminUid: $adminUid
        );
    }
}
