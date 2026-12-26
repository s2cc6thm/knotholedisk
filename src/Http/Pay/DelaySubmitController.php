<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Pay\Input\PaymentDelaySubmitInput;
use KnotholeDisk\Http\Response;
use KnotholeDisk\User\UserRecord;

final class DelaySubmitController extends Controller
{
    public function handle(): Response
    {
        if (!$this->ctx->isLoggedIn()) {
            return Response::redirect('../user/login.php');
        }
        if (!$this->ctx->request->isPost() || !$this->ctx->csrf()->verifyRequest()) {
            return Response::empty(403);
        }
        $user = UserRecord::fromRow($this->ctx->auth->userRow() ?? []);
        $input = PaymentDelaySubmitInput::fromRequest($this->ctx->request);
        $service = $this->ctx->services()->billing()->delaySubmit();
        return $service->handle($this->ctx->uid(), $input);
    }
}
