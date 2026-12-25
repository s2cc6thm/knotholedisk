<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Pay;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Pay\Input\PaymentDelaySubmitInput;
use RainbowDrive\Http\Response;
use RainbowDrive\User\UserRecord;

final class DelaySubmitController extends Controller
{
    public function handle(): Response
    {
        if (!$this->ctx->isLoggedIn()) {
            return Response::redirect('../user/login.php');
        }
        $user = UserRecord::fromRow($this->ctx->auth->userRow() ?? []);
        $input = PaymentDelaySubmitInput::fromRequest($this->ctx->request);
        $service = $this->ctx->services()->billing()->delaySubmit();
        return $service->handle($this->ctx->uid(), $input);
    }
}
