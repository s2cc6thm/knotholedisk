<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\File\GuestSession;
use RainbowDrive\File\GuestTourRepository;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

$conf = App::conf();
$guestIds = GuestSession::getGuestFileIds();
$sessionIds = (isset($_SESSION['fileids']) && is_array($_SESSION['fileids'])) ? $_SESSION['fileids'] : [];
$mergeIds = array_values(array_unique(array_merge($guestIds, $sessionIds)));
$guestToken = GuestSession::getGuestToken();
$repository = new GuestTourRepository(App::db());
$files = $repository->listForGuest($guestToken, $mergeIds, 20);
$guestTotal = $repository->countForGuest($guestToken, $mergeIds);

View::page('tour/index', [
    'title' => '游客中心 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => ['tour-index.css'],
    'files' => $files,
    'fileCount' => count($files),
    'guestTotal' => $guestTotal,
]);
