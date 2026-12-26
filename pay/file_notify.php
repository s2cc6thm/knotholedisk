<?php

declare(strict_types=1);

$bootOptions = ['session' => false, 'bot_filter' => false];
require dirname(__DIR__) . '/bootstrap.php';
\KnotholeDisk\Http\Pay\FileNotifyController::run();
