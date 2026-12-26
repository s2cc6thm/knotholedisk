<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

final class HomeController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        if ($request->queryString('m') === 'mine') {
            return Response::redirect('tour/index.php');
        }

        $conf = $this->ctx->conf;
        $summary = ($this->ctx->services()->file()->fileStats())->publicSummary();
        $announcement = trim((string) ($conf['gonggao'] ?? ''));

        $pageCss = ['index.css'];
        $pageJs = ['index.js'];
        if ($announcement !== '') {
            $pageCss[] = 'announcement.css';
            $pageJs[] = 'announcement.js';
            $pageJs[] = 'announcement-boot.js';
        }

        return Response::html(View::htmlPageForContext($this->ctx, 'pages/index', [
            'title' => (string) ($conf['title'] ?? '树洞网盘'),
            'pageCss' => $pageCss,
            'pageJs' => $pageJs,
            'hostedFiles' => intval($summary['hosted_files']),
            'downloadCount' => intval($summary['download_count']),
            'registeredUsers' => intval($summary['registered_users']),
            'announcement' => $announcement,
        ]));
    }
}
