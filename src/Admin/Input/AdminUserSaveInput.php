<?php

declare(strict_types=1);

namespace RainbowDrive\Admin\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class AdminUserSaveInput
{
    use RequestValues;

    public function __construct(
        public readonly string $username,
        public readonly string $nickname,
        public readonly string $password,
        public readonly string $email,
        public readonly int $level,
        public readonly float $storageMb,
        public readonly float $trafficMb,
        public readonly bool $enable
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            username: self::postString($request, 'username'),
            nickname: self::postString($request, 'nickname'),
            password: self::postString($request, 'password'),
            email: self::postString($request, 'email'),
            level: self::postInt($request, 'level'),
            storageMb: max(0.0, self::postFloat($request, 'u_storage_quota')),
            trafficMb: max(0.0, self::postFloat($request, 'u_traffic_quota')),
            enable: $request->hasPost('enable')
        );
    }
}
