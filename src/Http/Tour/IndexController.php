<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Tour;

use RainbowDrive\File\GuestSession;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;

final class IndexController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        $session = $this->ctx->session;
        $guestIds = GuestSession::getGuestFileIds($session);
        $sessionIds = $session->get('fileids');
        $sessionIds = is_array($sessionIds) ? $sessionIds : [];
        $mergeIds = array_values(array_unique(array_merge($guestIds, $sessionIds)));
        $guestToken = GuestSession::getGuestToken($session);
        $repository = $this->ctx->services()->user()->guestTour();
        $files = $repository->listForGuest($guestToken, $mergeIds, 20);
        return Response::html(View::htmlPage('tour/index', [
            'title' => '游客中心 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['tour-index.css'],
            'files' => $files,
            'fileCount' => count($files),
            'guestTotal' => $repository->countForGuest($guestToken, $mergeIds),
        ]));
    }
}
