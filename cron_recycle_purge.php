<?php

declare(strict_types=1);

$bootOptions = ['session' => false, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';
\RainbowDrive\Http\Web\CronRecycleController::run();
