<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileRepository;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

if (!Auth::isUser()) {
    http_response_code(403);
    exit;
}

$row = (new FileRepository(App::db()))->findActiveById(Request::int($_GET, 'id'), Auth::id());
if (!is_array($row)) {
    http_response_code(404);
    exit;
}

$ext = strtolower((string) $row['type']);
if ($ext === '') {
    $ext = strtolower(pathinfo((string) $row['name'], PATHINFO_EXTENSION));
}
$allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'avif', 'heic', 'ico'];
if (!in_array($ext, $allowed, true)) {
    http_response_code(415);
    exit;
}

header('Cache-Control: private, max-age=3600');
FileDelivery::fileOutput((string) $row['hash'], $ext, intval($row['size']), (string) $row['name'], true, false, App::conf(), App::stor());
