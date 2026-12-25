<?php

declare(strict_types=1);

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';
\RainbowDrive\Http\User\SecurityPageController::run();
