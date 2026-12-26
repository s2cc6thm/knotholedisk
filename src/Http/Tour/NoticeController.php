<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Tour;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

final class NoticeController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        return Response::html(View::htmlPageForContext($this->ctx, 'tour/notice', [
            'title' => '游客公告 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['tour-notice.css'],
            'notice' => (string) ($conf['tour_notice'] ?? ''),
        ]));
    }
}
