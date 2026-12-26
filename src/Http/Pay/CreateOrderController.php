<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Pay\Input\PaymentCreateOrderInput;
use KnotholeDisk\Http\Response;

final class CreateOrderController extends Controller
{
    public function handle(): Response
    {
        if (!$this->ctx->isLoggedIn()) {
            return Response::redirect('../user/login.php');
        }
        if (!$this->ctx->request->isPost() || !$this->ctx->csrf()->verifyRequest()) {
            return Response::empty(403);
        }
        $input = PaymentCreateOrderInput::fromRequest($this->ctx->request);
        return ($this->ctx->services()->billing()->paymentCheckout())->handle($this->ctx->uid(), $input);
    }
}
