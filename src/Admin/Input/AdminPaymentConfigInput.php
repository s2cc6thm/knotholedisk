<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;
use KnotholeDisk\User\Upload\UploadedFile;

final class AdminPaymentConfigInput
{
    use RequestValues;

    public function __construct(
        public readonly bool $epayEnabled,
        public readonly bool $delayEnabled,
        public readonly string $epayApi,
        public readonly string $epayPid,
        public readonly string $epayKey,
        public readonly string $delayAdminEmail,
        public readonly ?UploadedFile $qqpayQr,
        public readonly ?UploadedFile $wxpayQr,
        public readonly ?UploadedFile $alipayQr,
        public readonly bool $clearQqpay,
        public readonly bool $clearWxpay,
        public readonly bool $clearAlipay
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            epayEnabled: $request->hasPost('epay_enabled'),
            delayEnabled: $request->hasPost('delay_enabled'),
            epayApi: self::postString($request, 'epay_api'),
            epayPid: self::postString($request, 'epay_pid'),
            epayKey: self::postString($request, 'epay_key'),
            delayAdminEmail: self::postString($request, 'delay_admin_email'),
            qqpayQr: UploadedFile::fromRequest($request, 'delay_qqpay_qr'),
            wxpayQr: UploadedFile::fromRequest($request, 'delay_wxpay_qr'),
            alipayQr: UploadedFile::fromRequest($request, 'delay_alipay_qr'),
            clearQqpay: $request->hasPost('clear_qqpay'),
            clearWxpay: $request->hasPost('clear_wxpay'),
            clearAlipay: $request->hasPost('clear_alipay')
        );
    }
}
