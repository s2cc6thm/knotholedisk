<?php

declare(strict_types=1);

namespace RainbowDrive\Admin\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class AdminEmailConfigInput
{
    use RequestValues;

    public function __construct(
        public readonly string $smtpServer,
        public readonly int $smtpPort,
        public readonly string $smtpUser,
        public readonly string $smtpPass,
        public readonly string $smtpSecure,
        public readonly string $fromEmail,
        public readonly string $fromName,
        public readonly bool $enabled
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            smtpServer: self::postString($request, 'smtp_server'),
            smtpPort: self::postInt($request, 'smtp_port'),
            smtpUser: self::postString($request, 'smtp_user'),
            smtpPass: self::postString($request, 'smtp_pass'),
            smtpSecure: self::postString($request, 'smtp_secure'),
            fromEmail: self::postString($request, 'from_email'),
            fromName: self::postString($request, 'from_name'),
            enabled: $request->hasPost('is_enabled')
        );
    }
}
