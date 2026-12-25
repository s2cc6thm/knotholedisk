<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Pay\Input\PaymentFileCreateInput;
use RainbowDrive\Http\Response;

final class FileCreateController extends Controller
{
    public function handle(): Response
    {
        $input = PaymentFileCreateInput::fromRequest($this->ctx->request);
        $service = $this->ctx->services()->billing()->filePaymentEntry();
        return $service->handle($this->ctx->uid(), $this->ctx->isLoggedIn(), $input);
    }
}
