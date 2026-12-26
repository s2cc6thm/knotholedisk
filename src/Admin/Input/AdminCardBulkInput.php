<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminCardBulkInput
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
        $ids = [];
        if (is_array($raw)) {
            foreach ($raw as $value) {
                $id = is_scalar($value) ? (int) $value : 0;
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }
        return new self(self::postString($request, 'do'), array_values(array_unique($ids)));
    }
}
