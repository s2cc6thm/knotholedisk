<?php

declare(strict_types=1);

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';
\KnotholeDisk\Http\User\DelayPaymentController::run();
