<?php

declare(strict_types=1);

$bootOptions = ['session' => true, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';
\RainbowDrive\Http\Web\DownloadController::run();
