<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class DiskController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $conf = $this->ctx->conf;
        return Response::html(View::htmlPage('user/disk', [
            'title' => '我的网盘 - ' . (string) ($conf['title'] ?? ''),
            'csrfToken' => Security::csrfToken(),
            'pageCss' => [
                'disk/layout.css',
                'disk/dialogs.css',
                'disk/toolbar.css',
                'disk/list.css',
                'disk/overlays.css',
                'disk/responsive.css',
            ],
            'cdnJs' => ['layer_js'],
            'pageJs' => [
                'folder-selector.js',
                'disk/core.js',
                'disk/list.js',
                'disk/sort.js',
                'disk/menu.js',
                'disk/dialogs.js',
                'disk/share.js',
                'disk/batch.js',
                'user/disk-bindings.js',
            ],
        ]));
    }
}
