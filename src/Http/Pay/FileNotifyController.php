<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Pay\Input\PaymentNotifyInput;
use KnotholeDisk\Http\Response;

final class FileNotifyController extends Controller
{
    public function handle(): Response
    {
        $input = PaymentNotifyInput::fromRequest($this->ctx->request);
        return ($this->ctx->services()->billing()->filePaymentNotify())->handle($input);
    }
}
