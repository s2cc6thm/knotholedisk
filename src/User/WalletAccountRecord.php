<?php

declare(strict_types=1);

namespace RainbowDrive\User;

final class WalletAccountRecord
{
    public function __construct(
        public readonly float $balance
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(round((float) ($row['balance'] ?? 0), 2));
    }
}
