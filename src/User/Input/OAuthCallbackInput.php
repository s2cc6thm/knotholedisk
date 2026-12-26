<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Input;

use KnotholeDisk\Http\Request;

final class OAuthCallbackInput
{
    public function __construct(
        public readonly string $code,
        public readonly ?string $state,
        public readonly ?string $type
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $code = $request->query('code');
        $state = $request->query('state');
        $type = $request->query('type');
        return new self(
            code: is_string($code) ? $code : '',
            state: is_string($state) ? $state : null,
            type: is_string($type) ? $type : null
        );
    }
}
