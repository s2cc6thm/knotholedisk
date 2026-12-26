<?php

declare(strict_types=1);

$bootOptions = ['install' => true, 'session' => true, 'bot_filter' => false];
require dirname(__DIR__) . '/bootstrap.php';
\KnotholeDisk\Http\Install\IndexController::run();
