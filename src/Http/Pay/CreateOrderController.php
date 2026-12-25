<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Pay\Input\PaymentCreateOrderInput;
use RainbowDrive\Http\Response;

final class CreateOrderController extends Controller
{
    public function handle(): Response
    {
        if (!$this->ctx->isLoggedIn()) {
            return Response::redirect('../user/login.php');
        }
        $input = PaymentCreateOrderInput::fromRequest($this->ctx->request);
        return ($this->ctx->services()->billing()->paymentCheckout())->handle($this->ctx->uid(), $input);
    }
}
