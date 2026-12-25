<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

final class CardValidationResult
{
    public function __construct(
        public readonly int $code,
        public readonly string $message = '',
        public readonly ?CardRecord $card = null
    ) {
    }

    public static function valid(CardRecord $card): self
    {
        return new self(CardCode::OK, '', $card);
    }

    public static function invalid(int $code, string $message): self
    {
        return new self($code, $message, null);
    }

    public function isValid(): bool
    {
        return $this->code === CardCode::OK && $this->card !== null;
    }

    public function toArray(): array
    {
        if ($this->isValid() && $this->card !== null) {
            return ['code' => $this->code, 'card' => $this->card->toArray()];
        }
        return ['code' => $this->code, 'msg' => $this->message];
    }
}
