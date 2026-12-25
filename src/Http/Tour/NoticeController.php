<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Tour;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;

final class NoticeController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        return Response::html(View::htmlPage('tour/notice', [
            'title' => '游客公告 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['tour-notice.css'],
            'notice' => (string) ($conf['tour_notice'] ?? ''),
        ]));
    }
}
