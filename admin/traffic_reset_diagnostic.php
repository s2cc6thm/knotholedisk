<?php

declare(strict_types=1);

define('IN_ADMIN', true);
$isCli = PHP_SAPI === 'cli';
$bootOptions = ['session' => !$isCli];
require dirname(__DIR__) . '/bootstrap.php';
\KnotholeDisk\Http\Admin\TrafficResetDiagnosticController::run();
