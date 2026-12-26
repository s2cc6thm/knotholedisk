<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\File\GuestSession;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\View;

final class GuestController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        $session = $this->ctx->session;
        $guestIds = GuestSession::getGuestFileIds($session, (string) ($conf['syskey'] ?? ''));
        $sessionIds = $session->get('fileids');
        $sessionIds = is_array($sessionIds) ? $sessionIds : [];
        $mergeIds = array_values(array_unique(array_merge($guestIds, $sessionIds)));
        $guestToken = GuestSession::getGuestToken($session);
        $repository = $this->ctx->services()->user()->guestFiles();
        $files = $repository->listForGuest($guestToken, $mergeIds, 20);
        return Response::html(View::htmlPageForContext($this->ctx, 'pages/guest', [
            'title' => '游客中心 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['guest.css'],
            'files' => $files,
            'fileCount' => count($files),
            'guestTotal' => $repository->countForGuest($guestToken, $mergeIds),
            'notice' => (string) ($conf['guest_notice'] ?? ''),
        ]));
    }
}
