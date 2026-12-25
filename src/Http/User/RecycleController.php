<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\Http\Controller;
use RainbowDrive\File\FileRecord;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\Input\RecycleActionInput;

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
            $flash = $service->handleRecyclePost($uid, RecycleActionInput::fromRequest($this->ctx->request));
        }
        $files = array_map(static fn (FileRecord $file): array => $file->toRow(), $service->recycleFiles($uid));
        return Response::html(View::htmlPage('user/recycle', [
            'title' => '回收站 - ' . (string) ($conf['title'] ?? ''),
            'csrf' => Security::csrfToken(),
            'flash' => $flash,
            'files' => $files,
            'pageCss' => ['recycle.css'],
        ]));
    }
}
