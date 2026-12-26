<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminIpBanAddInput
{
    use RequestValues;

    public function __construct(
        public readonly string $ip,
        public readonly string $remark,
        public readonly int $expire
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            ip: self::postString($request, 'ip'),
            remark: self::postString($request, 'remark'),
            expire: self::postInt($request, 'expire')
        );
    }
}
