<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileRepository;

$bootOptions = ['session' => false, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$token = (string) ($_GET['token'] ?? '');
$expected = (string) ($conf['recycle_cron_token'] ?? '');
if ($expected === '' || !hash_equals($expected, $token)) {
    http_response_code(403);
    exit("Forbidden\n");
}

$repository = new FileRepository($db);
$lifecycle = new FileLifecycleService($db, App::stor(), $conf, App::clientIp());
$rows = $repository->listDuePurge(200);
$purged = 0;
$physical = 0;
foreach ($rows as $file) {
    $hash = (string) ($file['hash'] ?? '');
    $references = $repository->countByHash($hash);
    if ($lifecycle->purge($file, 0, 'cron')) {
        $purged++;
        if ($references <= 1) {
            $physical++;
        }
    }
}
header('Content-Type: text/plain; charset=UTF-8');
echo 'ok purged=' . $purged . ' physical_deleted=' . $physical . "\n";
