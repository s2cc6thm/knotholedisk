<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\WebDav\WebDavServer;

$bootOptions = ['session' => false, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';

(new WebDavServer(App::db(), App::stor(), App::conf(), App::clientIp()))->handle();
