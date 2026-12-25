<?php

declare(strict_types=1);

namespace RainbowDrive\Admin\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class AdminWithdrawalReviewInput
{
    use RequestValues;

    public function __construct(
        public readonly int $id,
        public readonly string $action,
        public readonly string $reason
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            id: self::postInt($request, 'id'),
            action: self::postString($request, 'action'),
            reason: self::postString($request, 'reason')
        );
    }
}
