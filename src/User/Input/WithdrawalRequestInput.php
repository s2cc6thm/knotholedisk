<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;
use RainbowDrive\User\Upload\UploadedFile;

final class WithdrawalRequestInput
{
    use RequestValues;

    public function __construct(
        public readonly string $csrfToken,
        public readonly string $captcha,
        public readonly float $amount,
        public readonly ?UploadedFile $qrFile
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $amount = self::postString($request, 'amount');
        return new self(
            csrfToken: self::postString($request, 'csrf_token'),
            captcha: trim(self::postString($request, 'captcha')),
            amount: round((float) $amount, 2),
            qrFile: UploadedFile::fromRequest($request, 'qr')
        );
    }
}
