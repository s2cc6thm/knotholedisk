<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

header('Location: ' . (Auth::isUser() ? 'user_center.php' : 'login.php'), true, 302);
exit;
