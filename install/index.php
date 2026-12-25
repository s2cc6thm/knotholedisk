<?php

declare(strict_types=1);

$bootOptions = ['install' => true, 'session' => true, 'tx_protect' => false];
require dirname(__DIR__) . '/bootstrap.php';
\RainbowDrive\Http\Install\IndexController::run();
