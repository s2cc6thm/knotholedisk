<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FilePageRepository;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\File\FileViewType;
use RainbowDrive\Security\HtmlSanitizer;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$shareKey = isset($_GET['key']) && is_scalar($_GET['key']) ? trim((string) $_GET['key']) : '';
$pwd = isset($_GET['pwd']) && is_scalar($_GET['pwd']) ? trim((string) $_GET['pwd']) : '';

if ($shareKey === '') {
    StatusPage::render([
        'code' => 400,
        'badge' => '400',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '分享链接无效',
        'message' => '缺少有效的分享标识，请检查链接是否完整。',
    ]);
}

$row = (new FileRepository($db))->findActiveByShareKey($shareKey);
if (!is_array($row)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '分享文件不存在',
        'message' => '该分享链接已失效，或对应文件已被删除。',
    ]);
}
if (intval($row['block'] ?? 0) >= 1) {
    StatusPage::render([
        'code' => 403,
        'badge' => '403',
        'tone' => 'danger',
        'icon' => 'fa-ban',
        'title' => '文件已被屏蔽',
        'message' => '该文件因违规或安全原因已被管理员屏蔽，无法继续访问。',
    ]);
}

$isOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid);
if (!$isOwner && !FileSharePolicy::isAccessAllowed($row, false, FileSharePolicy::CHANNEL_NORMAL)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '分享链接已失效',
        'message' => '文件所有者已关闭该普通分享链接，或链接已超过有效期。',
    ]);
}

$needPwd = !empty($row['pwd']) && !$isOwner;
$sessionKey = 'share_pwd_' . $shareKey;
if ($needPwd) {
    if ($pwd !== '') {
        $pwdVerified = FileAccessPolicy::verifyPassword($pwd, (string) $row['pwd']);
        if ($pwdVerified) {
            $_SESSION[$sessionKey] = true;
        }
    } else {
        $pwdVerified = isset($_SESSION[$sessionKey]) && $_SESSION[$sessionKey] === true;
    }
} else {
    $pwdVerified = true;
}

if ($pwdVerified) {
    FileSharePolicy::grantNormalAccess($row);
}
$payments = new FilePaymentService($db, $conf, $isLoggedIn);
if ($pwdVerified && FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
    header('Location: file_pay.php?hash=' . rawurlencode((string) $row['hash']));
    exit;
}
if ($pwdVerified && !$isOwner) {
    (new FilePageRepository($db))->incrementShareCount(intval($row['id']));
}
if ($pwdVerified && $pwd !== '' && $needPwd) {
    header('Location: ' . App::siteUrl() . 'share.php?key=' . rawurlencode($shareKey));
    exit;
}

$name = (string) ($row['name'] ?? '');
$type = (string) ($row['type'] ?? '');
$hash = (string) ($row['hash'] ?? '');
$siteUrl = App::siteUrl();
$downUrl = 'down.php?hash=' . $hash;
$viewUrl = 'view.php?hash=' . $hash . '.' . $type;
$pwdParam = $pwdVerified && $pwd !== '' ? '&pwd=' . rawurlencode($pwd) : '';
$downUrlFull = $siteUrl . $downUrl . $pwdParam;
$viewUrlFull = $siteUrl . $viewUrl . $pwdParam;
$viewType = FileFormatter::getViewType($type, $conf);
$officeUrl = $viewType === FileViewType::OFFICE->value
    ? 'https://view.officeapps.live.com/op/view.aspx?src=' . rawurlencode($downUrlFull)
    : '';
$shareNotice = (string) ($row['share_notice'] ?? '');
$shareNoticeHtml = $shareNotice !== '' ? HtmlSanitizer::sanitize($shareNotice) : '';

View::page('pages/share', [
    'title' => '文件分享 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => ['share.css'],
    'shareKey' => $shareKey,
    'needPwd' => $needPwd,
    'pwdVerified' => $pwdVerified,
    'pwdError' => $needPwd && !$pwdVerified && $pwd !== '',
    'name' => $name,
    'type' => $type,
    'size' => intval($row['size'] ?? 0),
    'sizeFormatted' => FileFormatter::sizeFormat(intval($row['size'] ?? 0)),
    'addtime' => (string) ($row['addtime'] ?? ''),
    'count' => intval($row['count'] ?? 0),
    'shareCount' => intval($row['share_count'] ?? 0),
    'block' => intval($row['block'] ?? 0),
    'viewType' => (string) $viewType,
    'fileIcon' => FileFormatter::typeToIcon($type, $conf),
    'fileTone' => FileFormatter::fileTypeTone($type),
    'shareNoticeHtml' => $shareNoticeHtml,
    'downUrlFull' => $downUrlFull,
    'viewUrlFull' => $viewUrlFull,
    'officeUrl' => $officeUrl,
]);
