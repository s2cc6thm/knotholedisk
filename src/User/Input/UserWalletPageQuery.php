<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

use RainbowDrive\Http\Request;

final class UserWalletPageQuery
{
    public function __construct(
        public readonly int $ledgerPage,
        public readonly int $withdrawPage,
        public readonly array $filteredQuery
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $filtered = [];
        foreach ($request->query as $key => $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $filtered[$key] = (string) $value;
            }
        }
        return new self(
            ledgerPage: $request->queryInt('ledger_page', 1),
            withdrawPage: $request->queryInt('withdraw_page', 1),
            filteredQuery: $filtered
        );
    }
}
