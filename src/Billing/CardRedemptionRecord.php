<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

final class CardRedemptionRecord
{
    public function __construct(
        public readonly string $cardCode,
        public readonly string $addTime
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            cardCode: (string) ($row['card_code'] ?? ''),
            addTime: (string) ($row['addtime'] ?? '')
        );
    }

    public function toArray(): array
    {
        return [
            'card_code' => $this->cardCode,
            'addtime' => $this->addTime,
        ];
    }
}
