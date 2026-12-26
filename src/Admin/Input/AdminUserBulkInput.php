<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminUserBulkInput
{
    use RequestValues;

    public function __construct(
        public readonly string $do,
        public readonly array $ids
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $rawIds = $request->post('ids');
        if (is_array($rawIds)) {
            $ids = $rawIds;
        } elseif ($request->post('uid') !== null) {
            $ids = [$request->post('uid')];
        } else {
            $ids = [];
        }
        return new self(self::postTrimmed($request, 'do'), $ids);
    }
}
