<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Pay\Input\PaymentNotifyInput;
use RainbowDrive\Http\Response;

final class FileNotifyController extends Controller
{
    public function handle(): Response
    {
        $input = PaymentNotifyInput::fromRequest($this->ctx->request);
        return ($this->ctx->services()->billing()->filePaymentNotify())->handle($input);
    }
}
