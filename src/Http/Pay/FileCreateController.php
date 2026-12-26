<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Pay\Input\PaymentFileCreateInput;
use KnotholeDisk\Http\Response;

final class FileCreateController extends Controller
{
    public function handle(): Response
    {
        if (!$this->ctx->request->isPost() || !$this->ctx->csrf()->verifyRequest()) {
            return Response::empty(403);
        }
        $input = PaymentFileCreateInput::fromRequest($this->ctx->request);
        $service = $this->ctx->services()->billing()->filePaymentEntry();
        return $service->handle($this->ctx->uid(), $this->ctx->isLoggedIn(), $input);
    }
}
