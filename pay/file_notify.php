<?php

declare(strict_types=1);

$bootOptions = ['session' => false, 'tx_protect' => false];
require dirname(__DIR__) . '/bootstrap.php';
\RainbowDrive\Http\Pay\FileNotifyController::run();
