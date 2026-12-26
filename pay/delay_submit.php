<?php

declare(strict_types=1);

$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
\KnotholeDisk\Http\Pay\DelaySubmitController::run();
