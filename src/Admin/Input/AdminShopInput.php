<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminShopInput
{
    use RequestValues;

    public function __construct(
        public readonly string $action,
        public readonly int $id,
        public readonly string $productType,
        public readonly float $storageMb,
        public readonly float $trafficMb,
        public readonly float $price,
        public readonly string $title,
        public readonly string $description,
        public readonly int $sort,
        public readonly bool $status
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            action: self::postString($request, 'action'),
            id: self::postInt($request, 'id'),
            productType: self::postString($request, 'product_type', 'storage'),
            storageMb: max(0.0, self::postFloat($request, 'storage_mb')),
            trafficMb: max(0.0, self::postFloat($request, 'traffic_mb')),
            price: self::postFloat($request, 'price'),
            title: self::postTrimmed($request, 'title'),
            description: self::postTrimmed($request, 'description'),
            sort: self::postInt($request, 'sort'),
            status: $request->hasPost('status')
        );
    }
}
