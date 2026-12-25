<?php

declare(strict_types=1);

/* 卡密兑换执行结果 DTO。 */

namespace RainbowDrive\Billing;

use RainbowDrive\Core\ApiCode;

final class CardRedeemResult
{
    public function __construct(
        public readonly int $code,
        public readonly string $message,
        public readonly int $storageAdded = 0,
        public readonly int $trafficAdded = 0,
        public readonly bool $levelUpgraded = false
    ) {
    }

    public static function succeeded(string $message, int $storageAdded, int $trafficAdded, bool $levelUpgraded): self
    {
        return new self(ApiCode::OK->value, $message, $storageAdded, $trafficAdded, $levelUpgraded);
    }

    public static function failed(int $code, string $message): self
    {
        return new self($code, $message);
    }

    public function isSucceeded(): bool
    {
        return $this->code === ApiCode::OK->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if (!$this->isSucceeded()) {
            return ['code' => $this->code, 'msg' => $this->message];
        }
        $result = [
            'code' => $this->code,
            'msg' => $this->message,
            'storage_added' => $this->storageAdded,
            'traffic_added' => $this->trafficAdded,
        ];
        if ($this->levelUpgraded) {
            $result['level_upgraded'] = true;
        }
        return $result;
    }
}
