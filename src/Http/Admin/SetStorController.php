<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class SetStorController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        return Response::html(View::htmlAdmin('admin/pages/set_stor', [
            'title' => '存储类型设置',
            'pageCss' => ['admin-set-stor.css', 'admin-pages/common.css'],
            'pageJs' => ['admin-set-stor.js'],
            'csrf' => Security::csrfToken(),
            'conf' => $this->ctx->conf,
        ]));
    }
}
