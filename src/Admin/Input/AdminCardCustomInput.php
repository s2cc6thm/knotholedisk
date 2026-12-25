<?php

declare(strict_types=1);

namespace RainbowDrive\Admin\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Billing\CardType;
use RainbowDrive\Http\Request;

final class AdminCardCustomInput
{
    use RequestValues;

    public function __construct(
        public readonly string $cardType,
        public readonly int $storageQuota,
        public readonly int $trafficQuota,
        public readonly int $expireDays,
        public readonly string $remark,
        public readonly int $adminUid,
        public readonly int $count
    ) {
    }

    public static function fromRequest(Request $request, int $adminUid): self
    {
        $cardTypeRaw = $request->post('card_type');
        $cardType = is_scalar($cardTypeRaw) ? trim((string) $cardTypeRaw) : CardType::STORAGE;
        return new self(
            cardType: $cardType,
            storageQuota: self::postInt($request, 'storage_quota'),
            trafficQuota: self::postInt($request, 'traffic_quota'),
            expireDays: self::postInt($request, 'expire_days'),
            remark: self::postTrimmed($request, 'remark'),
            adminUid: $adminUid,
            count: self::postInt($request, 'count', 1)
        );
    }
}
