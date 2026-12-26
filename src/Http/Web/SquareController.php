<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\QuotaResource;

final class SquareController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $searchEnabled = intval($conf['filesearch'] ?? 0) === 1;
        $keyword = $searchEnabled ? $request->queryString('kw') : '';
        $keyword = $keyword !== '' ? $keyword : null;
        $repository = $this->ctx->services()->file()->publicFiles();
        $total = $repository->count($keyword);
        $pageSize = 20;
        $pages = max(1, (int) ceil($total / $pageSize));
        $page = max(1, $request->queryInt('page', 1));
        if ($page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $pageSize;
        $rows = $repository->list($keyword, $offset, $pageSize);
        $quotaService = $this->ctx->services()->user()->quota();
        $items = [];
        foreach ($rows as $row) {
            $quotaExceeded = false;
            $ownerUid = intval($row['uid'] ?? 0);
            if ($ownerUid > 0) {
                $owner = $repository->findOwner($ownerUid);
                if (is_array($owner)) {
                    $isOwner = $isLoggedIn && $ownerUid === $uid;
                    $quota = $quotaService->evaluateQuota($owner, $isOwner, QuotaResource::TRAFFIC);
                    if (!$quota->isAllowed() && !$isOwner) {
                        $quotaExceeded = true;
                    }
                }
            }
            $hash = (string) ($row['hash'] ?? '');
            $items[] = [
                'hash' => $hash,
                'name' => (string) ($row['name'] ?? ''),
                'type' => (string) ($row['type'] ?? ''),
                'size' => intval($row['size'] ?? 0),
                'addtime' => (string) ($row['addtime'] ?? ''),
                'viewUrl' => './file.php?hash=' . $hash . '&from=square',
                'downloadUrl' => './down.php?hash=' . $hash,
                'quotaExceeded' => $quotaExceeded,
            ];
        }

        $linkQuery = $keyword !== null ? '&kw=' . rawurlencode($keyword) : '';
        $numbers = [];
        if ($pages > 1) {
            $start = max(1, $page - 3);
            $end = min($pages, $page + 3);
            for ($i = $start; $i <= $end; $i++) {
                $numbers[] = ['page' => $i, 'url' => 'square.php?page=' . $i . $linkQuery, 'current' => $i === $page];
            }
        }
        $pager = [
            'page' => $page,
            'pages' => $pages,
            'numbers' => $numbers,
            'firstUrl' => $page > 1 ? 'square.php?page=1' . $linkQuery : '',
            'prevUrl' => $page > 1 ? 'square.php?page=' . ($page - 1) . $linkQuery : '',
            'nextUrl' => $page < $pages ? 'square.php?page=' . ($page + 1) . $linkQuery : '',
            'lastUrl' => $page < $pages ? 'square.php?page=' . $pages . $linkQuery : '',
        ];

        $announcement = trim((string) ($conf['gonggao'] ?? ''));
        $pageCss = ['square.css'];
        $pageJs = [];
        if ($announcement !== '') {
            $pageCss[] = 'announcement.css';
            $pageJs[] = 'announcement.js';
            $pageJs[] = 'announcement-boot.js';
        }
        $fromMine = $request->hasQuery('m');

        return Response::html(View::htmlPageForContext($this->ctx, 'pages/square', [
            'title' => '文件广场 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => $pageCss,
            'pageJs' => $pageJs,
            'heading' => '文件广场',
            'subtitle' => $fromMine ? '公开文件广场' : '浏览站内公开分享的文件，支持关键词检索、在线预览与直接下载。',
            'total' => $total,
            'keyword' => $keyword,
            'searchEnabled' => $searchEnabled,
            'fromMine' => $fromMine,
            'items' => $items,
            'pager' => $pager,
            'announcement' => $announcement,
        ]));
    }
}
