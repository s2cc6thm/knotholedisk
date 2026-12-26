<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;

final class DelayPaymentController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $service = $this->ctx->services()->user()->userContent();
        $result = $service->delayPaymentData($this->ctx->uid(), $this->ctx->request->queryString('order'));
        if (!$result['ok']) {
            $error = $result['error'] ?? [];
            return StatusPage::response(is_array($error) ? $error : []);
        }
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $data['pageCss'] = ['shop.css'];
        return Response::html(View::htmlPageForContext($this->ctx, 'user/delay_payment', $data));
    }
}
