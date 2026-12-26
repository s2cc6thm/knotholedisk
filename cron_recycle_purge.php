<?php

declare(strict_types=1);

$bootOptions = ['session' => false, 'bot_filter' => false];
require __DIR__ . '/bootstrap.php';
\KnotholeDisk\Http\Web\CronRecycleController::run();
