<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\User;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\Input\RecycleActionInput;

final class RecycleController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $service = $this->ctx->services()->user()->userContent();
        $flash = '';
        if ($this->ctx->request->isPost()) {
            $flash = $this->ctx->csrf()->verifyRequest()
                ? $service->handleRecyclePost($uid, RecycleActionInput::fromRequest($this->ctx->request))
                : '请求验证失败，请刷新页面后重试。';
        }
        $files = array_map(static fn (FileRecord $file): array => $file->toRow(), $service->recycleFiles($uid));
        return Response::html(View::htmlPageForContext($this->ctx, 'user/recycle', [
            'title' => '回收站 - ' . (string) ($conf['title'] ?? ''),
            'csrf' => $this->ctx->csrf()->token(),
            'flash' => $flash,
            'files' => $files,
            'pageCss' => ['recycle.css'],
        ]));
    }
}
