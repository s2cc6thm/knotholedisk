<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class DiskController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $conf = $this->ctx->conf;
        return Response::html(View::htmlPageForContext($this->ctx, 'user/disk', [
            'title' => '我的网盘 - ' . (string) ($conf['title'] ?? ''),
            'csrfToken' => $this->ctx->csrf()->token(),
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
