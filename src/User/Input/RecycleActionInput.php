<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class RecycleActionInput
{
    use RequestValues;

    public function __construct(
        public readonly string $csrfToken,
        public readonly int $id,
        public readonly string $action
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            csrfToken: self::postString($request, 'csrf_token'),
            id: self::postInt($request, 'id'),
            action: self::postTrimmed($request, 'action')
        );
    }
}
