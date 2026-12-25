<?php

declare(strict_types=1);

namespace RainbowDrive\Admin\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class AdminAccountSaveInput
{
    use RequestValues;

    public function __construct(
        public readonly string $user,
        public readonly string $oldPwd,
        public readonly string $newPwd,
        public readonly string $newPwd2
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            user: self::postString($request, 'user'),
            oldPwd: self::postString($request, 'oldpwd'),
            newPwd: self::postString($request, 'newpwd'),
            newPwd2: self::postString($request, 'newpwd2')
        );
    }
}
