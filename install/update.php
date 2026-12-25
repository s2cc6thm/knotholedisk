<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$bootOptions = ['install' => true];
require dirname(__DIR__) . '/bootstrap.php';
$command = new \RainbowDrive\Install\UpgradeCommand(ROOT, \RainbowDrive\Core\Bootstrap::loadDbConfig());
exit($command->run());
