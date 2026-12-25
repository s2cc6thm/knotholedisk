<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class UserCenterUpdateInput
{
    use RequestValues;

    public function __construct(
        public readonly string $action,
        public readonly string $csrfToken,
        public readonly string $nickname,
        public readonly string $email,
        public readonly string $oldPassword,
        public readonly string $newPassword,
        public readonly string $confirmPassword,
        public readonly string $socialType,
        public readonly string $code,
        public readonly string $cardCode
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            action: self::postTrimmed($request, 'action'),
            csrfToken: self::postString($request, 'csrf_token'),
            nickname: self::postString($request, 'nickname'),
            email: self::postString($request, 'email'),
            oldPassword: self::postString($request, 'old_password'),
            newPassword: self::postString($request, 'new_password'),
            confirmPassword: self::postString($request, 'confirm_password'),
            socialType: self::postString($request, 'social_type'),
            code: self::postString($request, 'code'),
            cardCode: self::postString($request, 'card_code')
        );
    }
}
