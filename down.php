<?php

declare(strict_types=1);

$bootOptions = ['session' => true, 'bot_filter' => false];
require __DIR__ . '/bootstrap.php';
\KnotholeDisk\Http\Web\DownloadController::run();
