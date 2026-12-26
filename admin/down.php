<?php

declare(strict_types=1);

define('IN_ADMIN', true);
$bootOptions = ['session' => false];
require dirname(__DIR__) . '/bootstrap.php';
\KnotholeDisk\Http\Admin\DownController::run();
