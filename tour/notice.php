<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

$conf = App::conf();

View::page('tour/notice', [
    'title' => '游客公告 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => ['tour-notice.css'],
    'notice' => (string) ($conf['tour_notice'] ?? ''),
]);
