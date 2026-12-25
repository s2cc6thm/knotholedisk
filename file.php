<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FilePageRepository;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\File\FileViewType;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';

$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$isLoggedIn = Auth::isUser();
$hash = isset($_GET['hash']) && is_scalar($_GET['hash']) ? trim((string) $_GET['hash']) : '';
if ($hash === '') {
    header('Location: ./');
    exit;
}

$files = new FileRepository($db);
$pageRepo = new FilePageRepository($db);
$row = $files->findActiveByHash($hash);
if (!is_array($row)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在或已被删除',
        'message' => '未找到对应的文件记录，链接可能已失效或文件已被移除。',
    ]);
}

if ($isLoggedIn && intval($row['uid']) === 0 && FileAccessPolicy::canClaimGuestFile($row)) {
    if ($pageRepo->claimGuestFile(intval($row['id']), $uid)) {
        (new QuotaService($db, $conf))->recalculateStorageUsed($uid);
        $row['uid'] = $uid;
        $row['guest_token'] = null;
    }
}

$isShareOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid);
if (!FileSharePolicy::isAccessAllowed($row, $isShareOwner, FileSharePolicy::CHANNEL_DIRECT)) {
    StatusPage::render([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '分享链接已关闭或已失效',
        'message' => '文件所有者已关闭该访问链接，或分享已超过有效期。',
    ]);
}

$payments = new FilePaymentService($db, $conf, $isLoggedIn);
if (FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
    header('Location: file_pay.php?hash=' . rawurlencode((string) $row['hash']));
    exit;
}

$pageCss = ['file.css', 'pages/file-detail.css'];
$pwdRequired = !empty($row['pwd']) && !$isShareOwner;
if ($pwdRequired) {
    $inputPwd = isset($_POST['pwd']) && is_scalar($_POST['pwd'])
        ? (string) $_POST['pwd']
        : (isset($_GET['pwd']) && is_scalar($_GET['pwd']) ? (string) $_GET['pwd'] : '');
    $pwdSubmitted = isset($_POST['pwd']) || isset($_GET['pwd']);
    $pwdValid = $inputPwd !== '' && FileAccessPolicy::verifyPassword($inputPwd, (string) $row['pwd']);
    if (!$pwdValid) {
        View::page('pages/file', [
            'title' => '文件查看 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => $pageCss,
            'showPasswordGate' => true,
            'pwdError' => $pwdSubmitted,
            'hash' => (string) $row['hash'],
        ]);
        exit;
    }
}

$ownerRow = intval($row['uid']) > 0 ? $pageRepo->findUserByUid(intval($row['uid'])) : false;
$quotaOwner = ['code' => 0, 'msg' => ''];
if (is_array($ownerRow)) {
    $quotaOwner = (new QuotaService($db, $conf))->checkQuota($ownerRow, false, QuotaResource::TRAFFIC);
}
$isOwner = $isLoggedIn && intval($row['uid']) === $uid;
$isQuotaExceededPublic = intval($quotaOwner['code'] ?? 0) !== 0;
$isQuotaExceeded = $isOwner ? false : $isQuotaExceededPublic;

$name = (string) ($row['name'] ?? '');
$type = (string) ($row['type'] ?? '');
$hashValue = (string) ($row['hash'] ?? '');
$block = intval($row['block'] ?? 0);
$hide = intval($row['hide'] ?? 0);
$isPaid = FilePaymentPolicy::isRequired($row);
$payPrice = number_format((float) ($row['pay_price'] ?? 0), 2, '.', '');
$siteUrl = App::siteUrl();
$downurl = 'down.php?hash=' . $hashValue;
$viewurl = 'view.php?hash=' . $hashValue . '.' . $type;
$lastTime = !empty($row['lasttime']) ? strtotime((string) $row['lasttime']) : time();
if ($lastTime === false) {
    $lastTime = time();
}
$query = 'v=' . $lastTime;
$downurlAll = $siteUrl . $downurl . '&' . $query;
$viewurlAll = $siteUrl . $viewurl . '&' . $query;

$normalFlagOn = intval($row['normal_share_enabled'] ?? 0) === 1;
if ($normalFlagOn && empty($row['share_key'])) {
    $shareKey = bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
    $pageRepo->updateFileShareKey(intval($row['id']), $shareKey);
    $row['share_key'] = $shareKey;
}
$shareLink = !empty($row['share_key']) ? $siteUrl . 'share.php?key=' . (string) $row['share_key'] : '';
$directShareEnabled = FileSharePolicy::isDirectEnabled($row);
$normalShareEnabled = FileSharePolicy::isNormalEnabled($row);
$thisUrl = $normalShareEnabled ? $shareLink : $downurlAll;
$isMine = $isShareOwner;
$viewType = FileFormatter::getViewType($type, $conf);
$typeIcon = FileFormatter::typeToIcon($type, $conf);

$fileType = 0;
$viewerTitle = '文件查看';
$viewerIcon = 'fa-file-o';
$htmlCode = '';
$htmlCode2 = '';
$ubbCode = '';
$officeUrl = '';
if ($viewType === FileViewType::IMAGE->value) {
    $fileType = 1;
    $viewerTitle = '图片查看器';
    $viewerIcon = 'fa-picture-o';
    $htmlCode = '<img src="' . $viewurlAll . '"/>';
    $ubbCode = '[img]' . $viewurlAll . '[/img]';
} elseif ($viewType === FileViewType::AUDIO->value) {
    $fileType = 2;
    $viewerTitle = '音乐播放器';
    $viewerIcon = 'fa-music';
    $htmlCode = '<audio id="bgmMusic" src="' . $viewurlAll . '" autoplay="autoplay" loop="loop" preload="auto"></audio>';
    $htmlCode2 = '<iframe src="' . $siteUrl . 'player.php?hash=' . $hashValue . '" width="407" scrolling="no" frameborder="0" height="70"></iframe>';
    $ubbCode = '[audio=X]' . $viewurlAll . '[/audio]';
} elseif ($viewType === FileViewType::VIDEO->value) {
    $fileType = 3;
    $viewerTitle = '视频播放器';
    $viewerIcon = 'fa-video-camera';
    $htmlCode = '<video id="movies" src="' . $viewurlAll . '" autobuffer="true" controls="" width="100%"></video>';
    $htmlCode2 = '<iframe src="' . $siteUrl . 'player.php?hash=' . $hashValue . '" width="800" height="500" scrolling="no" frameborder="0"></iframe>';
    $ubbCode = '[movie=320*180]' . $viewurlAll . '[/movie]';
} else {
    $fileType = 0;
    $htmlCode = '<a href="' . $downurlAll . '" target="_blank">' . $name . '</a>';
    $ubbCode = '[url=' . $downurlAll . ']' . $name . '[/url]';
    if ($viewType === FileViewType::OFFICE->value) {
        $officeUrl = 'https://view.officeapps.live.com/op/view.aspx?src=' . rawurlencode($downurlAll);
    }
}

$playerEnabled = $viewType === FileViewType::AUDIO->value || ($viewType === FileViewType::VIDEO->value && $block === 0);
$plug = '';
$cdnJs = ['layer_js', 'clipboard_js'];
$cdnCss = [];
if ($viewType === FileViewType::AUDIO->value) {
    $cdnJs[] = 'aplayer_js';
    $cdnCss[] = 'aplayer_css';
}
if ($viewType === FileViewType::VIDEO->value && $block === 0) {
    if ($type === 'm3u8') {
        $plug = 'hls.js';
        $cdnJs[] = 'hls_js';
    } elseif ($type === 'flv' || $type === 'f4v') {
        $plug = 'flv.js';
        $cdnJs[] = 'flv_js';
    }
}
$pageJs = ['qrcode.min.js', 'file-tabs.js'];
if ($viewType === FileViewType::VIDEO->value && $block === 0) {
    $pageJs[] = 'ckplayer.min.js';
}
if ($playerEnabled) {
    $pageJs[] = 'player.js';
}
$pageJs[] = 'file.js';
$pageJs[] = 'pages/file-detail.js';

$maskedIp = (string) preg_replace('/\d+$/', '*', (string) ($row['ip'] ?? ''));
$fileSize = intval($row['size'] ?? 0);
$playerConfig = $playerEnabled
    ? [
        'viewType' => (string) $viewType,
        'name' => $name,
        'url' => $viewurlAll,
        'plug' => $plug,
        'cover' => 'assets/img/music.png',
    ]
    : null;

View::page('pages/file', [
    'title' => $viewerTitle,
    'pageCss' => $pageCss,
    'pageJs' => $pageJs,
    'cdnJs' => $cdnJs,
    'cdnCss' => $cdnCss,
    'showPasswordGate' => false,
    'csrfToken' => Security::csrfToken(),
    'row' => [
        'id' => intval($row['id']),
        'hash' => $hashValue,
        'name' => $name,
        'type' => $type,
        'size' => $fileSize,
        'size_text' => FileFormatter::sizeFormat($fileSize),
        'addtime' => (string) ($row['addtime'] ?? ''),
        'count' => intval($row['count'] ?? 0),
        'ip_masked' => $maskedIp,
        'block' => $block,
        'hide' => $hide,
        'type_icon' => $typeIcon,
    ],
    'viewer' => [
        'title' => $viewerTitle,
        'icon' => $viewerIcon,
        'fileType' => $fileType,
        'viewType' => (string) $viewType,
    ],
    'downloadUrl' => $downurl,
    'viewUrl' => $viewurl,
    'downUrlAll' => $downurlAll,
    'viewUrlAll' => $viewurlAll,
    'shareUrl' => $shareLink,
    'thisUrl' => $thisUrl,
    'directShareEnabled' => $directShareEnabled,
    'normalShareEnabled' => $normalShareEnabled,
    'isMine' => $isMine,
    'isOwner' => $isOwner,
    'isQuotaExceeded' => $isQuotaExceeded,
    'isQuotaExceededPublic' => $isQuotaExceededPublic,
    'quotaMessage' => (string) ($quotaOwner['msg'] ?? ''),
    'isPaid' => $isPaid,
    'payPrice' => $payPrice,
    'htmlCode' => $htmlCode,
    'htmlCode2' => $htmlCode2,
    'ubbCode' => $ubbCode,
    'officeUrl' => $officeUrl,
    'playerConfig' => $playerConfig,
    'managerReturnUrl' => $isLoggedIn ? 'user/disk.php' : 'tour/index.php',
    'ggFile' => (string) ($conf['gg_file'] ?? ''),
]);
