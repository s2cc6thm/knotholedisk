<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\File\FileTrafficGuard;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Support\View;
use RainbowDrive\User\TrafficAccessType;

$bootOptions = ['session' => false, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$db = App::db();
$conf = App::conf();
$stor = App::stor();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$isAdmin = Auth::isAdmin();
$clientIp = App::clientIp();

$pwd = isset($_GET['pwd']) && is_scalar($_GET['pwd']) ? (string) $_GET['pwd'] : null;
$hash = isset($_GET['hash']) && is_scalar($_GET['hash']) ? (string) $_GET['hash'] : '';
if ($hash !== '' && str_contains($hash, '.')) {
    $hash = substr($hash, 0, (int) strpos($hash, '.'));
}
if ($hash === '') {
    $path = isset($_SERVER['PATH_INFO']) ? (string) $_SERVER['PATH_INFO'] : '';
    if ($path === '' && isset($_SERVER['REQUEST_URI'])) {
        $requestUri = explode('?', (string) $_SERVER['REQUEST_URI'])[0];
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if (str_starts_with($requestUri, $scriptName)) {
            $path = substr($requestUri, strlen($scriptName));
        } elseif (preg_match('/view\.php\/(.+)$/', $requestUri, $matches) === 1) {
            $path = $matches[1];
        }
    }
    $url = '';
    if ($path !== '') {
        $segments = explode('/', $path);
        $length = count($segments);
        $url = $segments[$length - 1];
        if ($url === '' && $length > 1) {
            $url = $segments[$length - 2];
        }
    }
    $extension = explode('&', $url);
    if (count($extension) > 1) {
        $url = $extension[0];
        if ($pwd === null) {
            $candidate = $extension[count($extension) - 1];
            $pwd = str_starts_with($candidate, 'pwd=') ? substr($candidate, 4) : $candidate;
        }
    }
    $hash = str_contains($url, '.') ? substr($url, 0, (int) strpos($url, '.')) : $url;
}

$row = (new FileRepository($db))->findActiveByHash($hash);
if (!is_array($row)) {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('File not found');
}
if ((int) ($row['block'] ?? 0) >= 1) {
    header('Content-Type: ' . FileFormatter::minetype('gif'));
    readfile(ROOT . 'assets/img/block.gif');
    exit;
}

$isShareOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid);
if (!FileSharePolicy::isAccessAllowed($row, $isShareOwner, FileSharePolicy::CHANNEL_DIRECT)) {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('File not found');
}
if (!empty($row['pwd']) && !$isShareOwner) {
    if ($pwd === null || !FilePasswordService::verify($pwd, (string) $row['pwd'])) {
        http_response_code(403);
        View::render('common/file_password_gate', [
            'title' => '请输入密码查看文件',
            'heading' => '文件已加密',
            'subtitle' => '请输入访问密码以查看文件',
            'buttonText' => '验证密码',
            'method' => 'get',
            'action' => '',
            'hiddenFields' => ['hash' => $hash],
            'showError' => $pwd !== null,
        ]);
        exit;
    }
}

$payments = new FilePaymentService($db, $conf, $isLoggedIn);
if (FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
    header('Location: file_pay.php?hash=' . rawurlencode((string) $row['hash']));
    exit;
}

$storedHash = (string) $row['hash'];
if (!$stor->exists($storedHash)) {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('File not found in storage');
}
if (!FileFormatter::isView((string) $row['type'], $conf)) {
    http_response_code(415);
    header('Content-Type: text/plain');
    exit('File type not supported for preview');
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
header('Access-Control-Allow-Headers: Range');
header('Access-Control-Expose-Headers: Content-Length, Content-Range');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($method === 'HEAD') {
    header('Content-Type: ' . FileFormatter::minetype((string) $row['type']));
    header('Content-Length: ' . (int) $row['size']);
    if (StorageFactory::isRangeSupported($conf)) {
        header('Accept-Ranges: bytes');
    }
    exit;
}

$ownerUid = (int) $row['uid'];
$isOwner = $isLoggedIn && $ownerUid > 0 && $uid === $ownerUid;
$range = FileDelivery::getFileRange((int) $row['size']);
$trafficSize = is_array($range) ? ($range[1] - $range[0] + 1) : (int) $row['size'];
$guard = new FileTrafficGuard($db, $conf);
$charged = false;
$logId = 0;

$renderBlockedGif = static function (): never {
    header('Content-Type: ' . FileFormatter::minetype('gif'));
    readfile(ROOT . 'assets/img/block.gif');
    exit;
};

if (!$isOwner && !$isAdmin) {
    $quota = $guard->checkOwnerQuota($ownerUid, $trafficSize);
    if (($quota['code'] ?? 0) !== ApiCode::OK->value) {
        $renderBlockedGif();
    }
    $guard->enforceVisitorAnomalyPolicy($row, $ownerUid, $uid, $clientIp, 'preview');
    $charge = $guard->chargeAndLog($row, $storedHash, $ownerUid, $uid, $clientIp, TrafficAccessType::PREVIEW, $trafficSize, $range);
    if (!$charge['ok']) {
        $renderBlockedGif();
    }
    $charged = $charge['charged'];
    $logId = $charge['log_id'];
}

(new FileWriteRepository($db))->incrementDownload((int) $row['id']);
$ok = FileDelivery::fileOutput($storedHash, (string) $row['type'], (int) $row['size'], (string) $row['name'], true, $isAdmin, $conf, $stor);
if (!$ok) {
    $guard->refundIfCharged($ownerUid, $trafficSize, $charged, $logId);
}
