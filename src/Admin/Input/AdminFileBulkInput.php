<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminFileBulkInput
{
    use RequestValues;

    public function __construct(
        public readonly string $do,
        public readonly array $ids
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $raw = $request->post('ids');
        if (is_array($raw)) {
            $ids = $raw;
        } elseif ($request->post('hash') !== null) {
            $ids = [$request->postString('hash')];
        } else {
            $ids = [];
        }
        return new self(self::postTrimmed($request, 'do'), $ids);
    }
}
