<?php
include("./includes/common.php");

$title = '文件查看 - '.$conf['title'];
$is_file=true;

$hash = isset($_GET['hash'])?$_GET['hash']:exit("<script language='javascript'>window.location.href='./';</script>");
$row = $DB->getRow("SELECT * FROM pre_file WHERE hash=:hash AND lifecycle_status='active'", [':hash'=>$hash]);
if(!$row)exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"><link href="assets/css/layer-theme.css?v=11" rel="stylesheet"><script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script><script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script></head><body><script>layer.msg("文件不存在", {icon: 2, time: 900}, function(){ window.location.href="./"; });</script></body></html>');

if ($islogin2 && intval($row['uid']) === 0) {
    $sessionFileIds = isset($_SESSION['fileids']) ? $_SESSION['fileids'] : [];
    $guestFileIds = get_guest_file_ids();
    $guestToken = isset($_COOKIE['guest_user_token']) ? get_guest_token() : null;
    $ownsGuestFile = in_array($row['id'], $sessionFileIds) || in_array($row['id'], $guestFileIds)
        || ($guestToken && !empty($row['guest_token']) && hash_equals((string)$row['guest_token'], (string)$guestToken));
    if ($ownsGuestFile) {
        $claimed = $DB->exec("UPDATE pre_file SET uid=:uid, guest_token=NULL WHERE id=:id AND uid=0", [':uid'=>$uid, ':id'=>$row['id']]);
        if ($claimed !== false) {
            $storageUsed = intval($DB->getColumn("SELECT COALESCE(SUM(size), 0) FROM pre_file WHERE uid=:uid", [':uid'=>$uid]));
            $DB->exec("UPDATE pre_user SET storage_used=:storage_used WHERE uid=:uid", [':storage_used'=>$storageUsed, ':uid'=>$uid]);
            $row['uid'] = $uid;
            $row['guest_token'] = null;
        }
    }
}

$is_share_owner = ($islogin2 && intval($row['uid']) === intval($uid)) || (!$islogin2 && ((isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) && strtotime($row['addtime']) > strtotime('-7 days'));
if (!file_share_access_allowed($row, $is_share_owner, 'direct')) {
    http_response_code(404);
    exit('分享链接已关闭或已失效');
}
if (file_payment_is_required($row) && !file_payment_has_access($row, $uid)) {
    header('Location: file_pay.php?hash='.rawurlencode($row['hash']));
    exit;
}

$csrf_token = csrf_token();
include SYSTEM_ROOT.'header.php';

$userrow_owner = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid", [':uid'=>$row['uid']]);
$is_owner = ($islogin2 && $row['uid']==$uid);
$quota_owner = check_user_quota($userrow_owner, false, 'traffic');
$is_quota_exceeded_public = ($quota_owner['code'] !== 0);
$is_quota_exceeded = ($is_owner ? false : $is_quota_exceeded_public);

$name = $row['name'];
$type = $row['type'];
$safeName = htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8');

$downurl = 'down.php?hash='.$row['hash'];
$viewurl = 'view.php?hash='.$row['hash'].'.'.$type;

$v = isset($row['lasttime']) ? strtotime($row['lasttime']) : time();
$query = 'v='.$v;
$downurl_all = $siteurl.$downurl.'&'.$query;
$viewurl_all = $siteurl.$viewurl.'&'.$query;

$normalFlagOn = isset($row['normal_share_enabled']) && intval($row['normal_share_enabled']) === 1;
if($normalFlagOn && empty($row['share_key'])){
    $shareKey = substr(md5(uniqid((string)$row['uid'], true).mt_rand()), 0, 16);
    $DB->exec("UPDATE pre_file SET share_key=:k WHERE id=:fid", [':k'=>$shareKey, ':fid'=>$row['id']]);
    $row['share_key'] = $shareKey;
}
$shareLink = !empty($row['share_key']) ? $siteurl . 'share.php?key=' . $row['share_key'] : '';
$directShareEnabled = file_direct_share_is_enabled($row);
$normalShareEnabled = file_normal_share_is_enabled($row);
$thisurl = $normalShareEnabled ? $shareLink : $downurl_all;

$is_mine = false;
if($islogin2 && $row['uid']==$uid || !$islogin2 && ((isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) && strtotime($row['addtime'])>strtotime("-7 days")){
  $is_mine = true;
}

$view_type = get_view_type($type);

if($view_type == 'image'){
  $filetype = 1;
  $title = '图片查看器';
  $title_icon = 'fa-picture-o';
  $htmlcode = htmlspecialchars('<img src="'.$viewurl_all.'"/>');
  $ubbcode = '[img]'.$viewurl_all.'[/img]';
  $linktitle = '图片链接';
}elseif($view_type == 'audio'){
  $filetype = 2;
  $title = '音乐播放器';
  $title_icon = 'fa-music';
  $htmlcode = htmlspecialchars('<audio id="bgmMusic" src="'.$viewurl_all.'" autoplay="autoplay" loop="loop" preload="auto"></audio>');
  $htmlcode2 = htmlspecialchars('<iframe src="'.$siteurl.'player.php?hash='.$hash.'" width="407" scrolling="no" frameborder="0" height="70"></iframe>');
  $ubbcode = '[audio=X]'.$viewurl_all.'[/audio]';
  $linktitle = '音乐链接';
}elseif($view_type == 'video'){
  $filetype = 3;
  $title = '视频播放器';
  $title_icon = 'fa-video-camera';
  $htmlcode = htmlspecialchars('<video id="movies" src="'.$viewurl_all.'" autobuffer="true" controls="" width="100%"></video>');
  $htmlcode2 = htmlspecialchars('<iframe src="'.$siteurl.'player.php?hash='.$hash.'" width="800" height="500" scrolling="no" frameborder="0"></iframe>');
  $ubbcode = '[movie=320*180]'.$viewurl_all.'[/movie]';
  $linktitle = '视频链接';
}else{
  $filetype = 0;
  $title = '文件查看';
  $title_icon = 'fa-file-o';
  $htmlcode = htmlspecialchars('<a href="'.$downurl_all.'" target="_blank">'.$name.'</a>');
  $ubbcode = '[url='.$downurl_all.']'.$name.'[/url]';
  if($view_type == 'office'){
    $office_url = 'https://view.officeapps.live.com/op/view.aspx?src='.rawurlencode($downurl_all);
  }
}
?>
<style>
.fv-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
    gap: 20px;
    align-items: start;
}

.fv-main,
.fv-side {
    display: flex;
    flex-direction: column;
    gap: 20px;
    min-width: 0;
}

.fv-hero-name {
    word-break: break-word;
}

.fv-hero-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 12px;
}

.fv-meta-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 30px;
    padding: 0 11px;
    border: 1px solid var(--cb-border);
    border-radius: 999px;
    background-color: var(--cb-light-bg);
    color: var(--cb-text);
    font-size: 12.5px;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
}

.fv-meta-tag i {
    font-size: 12px;
    color: var(--cb-primary);
}

.fv-meta-tag.is-type {
    border-color: transparent;
    background-color: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
}

.fv-meta-tag.is-type i {
    color: currentColor;
}

.fv-meta-tag.is-time i {
    color: var(--cb-primary);
}

@media (max-width: 639.98px) {
    .fv-hero-meta {
        gap: 6px;
    }

    .fv-meta-tag {
        min-height: 28px;
        padding: 0 9px;
        font-size: 12px;
    }
}

.file-preview-area {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 240px;
    padding: 32px 24px;
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius);
    background-color: var(--cb-light-bg);
    text-align: center;
}

.file-preview-area img {
    max-width: 100%;
    max-height: 520px;
    border-radius: var(--cb-radius);
    box-shadow: var(--cb-shadow-md);
}

.file-preview-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 68px;
    height: 68px;
    margin-bottom: 16px;
    border-radius: var(--cb-radius);
    background-color: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 28px;
}

.file-preview-name {
    max-width: 100%;
    font-size: 18px;
    font-weight: 700;
    line-height: 1.4;
    color: var(--cb-heading);
    overflow-wrap: anywhere;
}

.file-preview-size {
    margin-top: 6px;
    margin-bottom: 20px;
    font-size: 13.5px;
    color: var(--cb-muted);
    font-variant-numeric: tabular-nums;
}

.file-preview-actions {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: center;
    gap: 12px;
}

.fv-video-wrap {
    border-radius: var(--cb-radius);
    overflow: hidden;
}

.file-tabs {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: stretch;
    gap: 4px;
    padding: 0 12px;
    background-color: var(--cb-light-bg);
    border-bottom: 1px solid var(--cb-border);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}

.file-tabs::-webkit-scrollbar {
    display: none;
}

.file-tab {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 48px;
    padding: 0 16px;
    border: 0;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    background: transparent;
    color: var(--cb-muted);
    font-size: 14px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: color 0.15s ease, border-color 0.15s ease;
}

.file-tab:hover {
    color: var(--cb-heading);
}

.file-tab.active {
    color: var(--cb-primary-dark);
    border-bottom-color: var(--cb-primary);
}

html.cb-dark .file-tab.active {
    color: var(--cb-primary);
}

.file-tab i {
    font-size: 14px;
    opacity: 0.85;
}

.tab-content-pane {
    display: none;
}

.tab-content-pane.active {
    display: block;
}

.link-input-group {
    display: flex;
    flex-direction: row;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.link-input-group:last-child {
    margin-bottom: 0;
}

.link-input-group label {
    width: 88px;
    flex-shrink: 0;
    margin: 0;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--cb-text);
    white-space: nowrap;
}

.link-input-group input {
    flex: 1 1 auto;
    min-width: 0;
    height: 44px;
    padding: 0 14px;
    border: 1px solid var(--cb-border-strong);
    border-radius: var(--cb-radius-sm);
    background-color: var(--cb-light-bg);
    color: var(--cb-heading);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 13px;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.link-input-group input:focus {
    outline: none;
    border-color: var(--cb-primary);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
}

.btn-copy {
    min-height: 44px;
    padding: 0 16px;
    flex-shrink: 0;
    white-space: nowrap;
}

.link-share-empty {
    padding: 24px 20px;
    border: 1px dashed var(--cb-border-strong);
    border-radius: var(--cb-radius-sm);
    background-color: var(--cb-light-bg);
    color: var(--cb-muted);
    text-align: center;
}

.link-share-empty.is-clickable {
    cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease;
}

.link-share-empty.is-clickable:hover,
.link-share-empty.is-clickable:focus-visible {
    outline: none;
    border-color: var(--cb-primary);
    background-color: var(--cb-primary-soft);
}

.link-share-empty-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    margin: 0 auto 10px;
    border-radius: 50%;
    background-color: var(--cb-surface);
    color: var(--cb-primary);
    font-size: 18px;
}

.link-share-empty-title {
    margin: 0;
    color: var(--cb-heading);
    font-size: 15px;
    font-weight: 600;
}

.link-share-empty-desc {
    margin: 6px 0 14px;
    font-size: 13px;
    line-height: 1.6;
}

.link-share-empty-action {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 36px;
    padding: 0 14px;
    border-radius: var(--cb-radius-sm);
    background-color: var(--cb-primary);
    color: #fff;
    font-size: 13px;
    font-weight: 600;
}

.file-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.file-info-item {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
    padding: 16px;
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius);
    background-color: var(--cb-light-bg);
}

.file-info-item .info-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--cb-muted);
}

.file-info-item .info-label i {
    color: var(--cb-primary);
}

.file-info-item .value {
    font-size: 15px;
    font-weight: 700;
    line-height: 1.4;
    color: var(--cb-heading);
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.manage-actions {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.manage-action-item {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 16px;
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius);
    background-color: var(--cb-light-bg);
    transition: border-color 0.15s ease;
}

.manage-action-item:hover {
    border-color: var(--cb-primary);
}

.manage-action-info {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1 1 auto;
    min-width: 0;
}

.manage-action-icon {
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--cb-radius-sm);
    background-color: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 16px;
}

.manage-action-icon.danger {
    background-color: var(--cb-danger-soft);
    color: var(--cb-danger-ink);
}

.manage-action-text {
    min-width: 0;
}

.manage-action-text h4 {
    margin: 0 0 2px;
    font-size: 14.5px;
    font-weight: 700;
    color: var(--cb-heading);
}

.manage-action-text h4.is-danger {
    color: var(--cb-danger);
}

.manage-action-text p {
    margin: 0;
    font-size: 13px;
    color: var(--cb-muted);
    overflow-wrap: anywhere;
}

.fv-side-body {
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--cb-text);
    overflow-wrap: anywhere;
}

.fv-side-title-icon {
    color: var(--cb-primary);
}

.qrcode-wrapper {
    display: flex;
    justify-content: center;
    padding: 8px;
}

.qrcode-pad {
    padding: 12px;
    border-radius: var(--cb-radius-sm);
    background-color: #ffffff;
    border: 1px solid var(--cb-border);
}

.quota-warning {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    margin-bottom: 16px;
    border: 1px solid var(--cb-warning);
    border-radius: var(--cb-radius);
    background-color: var(--cb-warning-soft);
    color: var(--cb-warning);
    font-size: 13.5px;
    font-weight: 500;
}

.quota-error {
    padding: 28px 20px;
    border: 1px solid var(--cb-danger-soft);
    border-radius: var(--cb-radius);
    background-color: var(--cb-danger-soft);
    color: var(--cb-danger-ink);
    text-align: center;
}

.quota-error i {
    display: block;
    margin-bottom: 12px;
    font-size: 36px;
    color: var(--cb-danger);
}

.quota-error h4 {
    margin: 0 0 6px;
    font-size: 16px;
    font-weight: 700;
    color: var(--cb-danger-ink);
}

.quota-error p {
    margin: 4px 0 0;
    font-size: 13.5px;
    color: var(--cb-danger-ink);
}

.fv-pending-tip {
    margin: 8px 0 0;
    color: var(--cb-warning);
    font-size: 13.5px;
    font-weight: 500;
}

.pwd-overlay {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    background-color: rgba(15, 23, 42, 0.56);
    backdrop-filter: blur(4px);
}

.pwd-modal {
    width: 100%;
    max-width: 400px;
    padding: 32px 24px;
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius);
    background-color: var(--cb-surface);
    box-shadow: var(--cb-shadow-md);
    text-align: center;
}

.pwd-modal .icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 64px;
    height: 64px;
    margin: 0 auto 16px;
    border-radius: var(--cb-radius);
    background-color: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 26px;
}

.pwd-modal h3 {
    margin: 0 0 20px;
    font-size: 18px;
    font-weight: 700;
    color: var(--cb-heading);
}

.pwd-modal input {
    width: 100%;
    height: 44px;
    padding: 0 14px;
    margin-bottom: 12px;
    border: 1px solid var(--cb-border-strong);
    border-radius: var(--cb-radius-sm);
    background-color: var(--cb-light-bg);
    color: var(--cb-heading);
    font-size: 14px;
    text-align: center;
}

.pwd-modal input:focus {
    outline: none;
    border-color: var(--cb-primary);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
}

.pwd-modal button {
    width: 100%;
}

.pwd-modal .error-msg {
    display: none;
    margin-top: 12px;
    color: var(--cb-danger);
    font-size: 13px;
    font-weight: 500;
}

@media (max-width: 991.98px) {
    .fv-layout {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 639.98px) {
    .file-preview-area {
        min-height: 196px;
        padding: 24px 16px;
    }

    .file-preview-actions {
        gap: 8px;
    }

    .file-preview-actions .cb-btn {
        padding: 0 14px;
        font-size: 13.5px;
    }

    .file-tabs {
        padding: 0 8px;
    }

    .file-tab {
        padding: 0 12px;
        font-size: 13.5px;
    }

    .link-input-group {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 8px;
    }

    .link-input-group label {
        grid-column: 1 / -1;
        width: auto;
    }

    .file-info-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .manage-action-item {
        padding: 12px;
        gap: 10px;
    }
}
</style>

<?php
$is_owner = ($islogin2 && $row['uid']==$uid) || (!$islogin2 && ((isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) && strtotime($row['addtime'])>strtotime("-7 days"));
if($row['pwd']!=null && !$is_owner){
    $is_valid = false;
    $info = password_get_info($row['pwd']);
    $input_pwd = isset($_GET['pwd']) ? $_GET['pwd'] : '';
    if ($info['algo'] != 0) {
        if (password_verify($input_pwd, $row['pwd'])) {
            $is_valid = true;
        }
    } else {
        if ($row['pwd'] == $input_pwd) {
            $is_valid = true;
        }
    }

    if (!$is_valid) { ?>
  <div class="pwd-overlay">
    <div class="pwd-modal">
      <div class="icon"><i class="fa fa-lock"></i></div>
      <h3>请输入访问密码</h3>
      <form method="get" action="">
        <input type="hidden" name="hash" value="<?php echo htmlspecialchars((string)$row['hash'], ENT_QUOTES, 'UTF-8'); ?>">
        <input type="password" name="pwd" id="pwd-input" placeholder="请输入密码" autofocus required>
        <button type="submit" id="pwd-submit" class="cb-btn cb-btn-alt-primary">确认访问</button>
      </form>
      <div class="error-msg" id="pwd-error"></div>
    </div>
  </div>
  <script>
  $(function() {
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('pwd')) {
      $('#pwd-error').text('密码错误，请重试').show();
    }
  });
  </script>
<?php
  include SYSTEM_ROOT.'footer.php';
  exit;
    }
}
?>

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 30%; left: 80%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa <?php echo $title_icon; ?>"></i> <?php echo htmlspecialchars($title); ?></span>
            <h1 class="fv-hero-name"><?php echo $safeName; ?></h1>
            <div class="fv-hero-meta">
                <span class="fv-meta-tag is-size"><i class="fa fa-hdd-o"></i><?php echo size_format($row['size']); ?></span>
                <span class="fv-meta-tag is-type"><i class="fa fa-file-o"></i><?php echo strtoupper(htmlspecialchars((string)($type ?: 'file'))); ?></span>
                <span class="fv-meta-tag is-time"><i class="fa fa-clock-o"></i>上传于 <?php echo htmlspecialchars((string)$row['addtime']); ?></span>
            </div>
        </div>
        <div class="cb-page-hero-actions">
            <a href="./" class="cb-btn cb-btn-alt-secondary">
                <i class="fa fa-home cb-icon-muted"></i>
                <span>返回首页</span>
            </a>
            <?php if(!$is_quota_exceeded && !($filetype == 3 && $row['block'] != 0)): ?>
            <a href="<?php echo $downurl; ?>" class="cb-btn cb-btn-alt-primary">
                <i class="fa fa-download cb-icon-muted"></i>
                <span>下载文件</span>
            </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="cb-content">
    <div class="fv-layout">
        <div class="fv-main">
            <section class="cb-block">
                <div class="cb-block-body">
<?php
if($is_owner && $is_quota_exceeded_public){
  echo '<div class="quota-warning"><i class="fa fa-exclamation-triangle"></i><span>提示：您的配额已超出限制（'.htmlspecialchars((string)$quota_owner['msg']).'），其他用户暂时无法通过外链下载或预览此文件。</span></div>';
}
if($is_quota_exceeded){
  echo '<div class="quota-error">
  <i class="fa fa-exclamation-triangle"></i>
  <h4>'.$safeName.'</h4>
  <p>'.size_format($row['size']).'</p>
  <p>'.htmlspecialchars((string)$quota_owner['msg']).'，文件暂时无法预览或下载。</p>
</div>';
}elseif($filetype==1){
  echo '<div class="file-preview-area"><a href="'.$viewurl.'" title="点击查看原图"><img alt="'.$safeName.'" src="'.$viewurl.'"></a></div>';
}elseif($filetype==2){
  echo '<div id="aplayer"></div>';
}elseif($filetype==3 && $row['block']==0){
  echo '<div class="videoplayer fv-video-wrap"></div>';
}elseif($filetype==3){
  echo '<div class="file-preview-area">
  <div class="file-preview-icon"><i class="fa '.type_to_icon($type).'"></i></div>
  <div class="file-preview-name">'.$safeName.'</div>
  <p class="fv-pending-tip">视频文件需审核通过后才能在线播放和下载，请等待审核通过。</p>
</div>';
}else{
  echo '<div class="file-preview-area">
  <div class="file-preview-icon"><i class="fa '.type_to_icon($type).'"></i></div>
  <div class="file-preview-name">'.$safeName.'</div>
  <div class="file-preview-size">'.size_format($row['size']).'</div>
  '.($view_type=='office'?'<div class="file-preview-actions"><a href="'.$office_url.'" class="cb-btn cb-btn-alt-secondary" target="_blank"><i class="fa fa-eye cb-icon-muted"></i><span>在线预览</span></a></div>':'').'
</div>';
}
?>
                </div>
            </section>

            <section class="cb-block">
                <div class="file-tabs" role="tablist">
                    <button type="button" class="file-tab active" data-tab="link" role="tab"><i class="fa fa-link"></i><span>文件链接</span></button>
                    <button type="button" class="file-tab" data-tab="code" role="tab"><i class="fa fa-code"></i><span>代码调用</span></button>
                    <button type="button" class="file-tab" data-tab="info" role="tab"><i class="fa fa-info-circle"></i><span>文件详情</span></button>
                    <?php if($is_mine){?><button type="button" class="file-tab" data-tab="manager" role="tab"><i class="fa fa-sliders"></i><span>管理</span></button><?php }?>
                </div>

                <div class="cb-block-body">
                    <div class="tab-content-pane active" id="tab-link">
                        <?php if($is_quota_exceeded){ echo '<div class="quota-error"><i class="fa fa-exclamation-triangle"></i><p>'.htmlspecialchars((string)$quota_owner['msg']).'，外链分享已失效。</p></div>'; } elseif(!$directShareEnabled && !$normalShareEnabled){ ?>
                        <div class="link-share-empty<?php echo $is_mine ? ' is-clickable' : ''; ?>"<?php if($is_mine){ ?> role="button" tabindex="0" onclick="open_share_settings_from_link(<?php echo intval($row['id']); ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();open_share_settings_from_link(<?php echo intval($row['id']); ?>);}"<?php } ?>>
                            <div class="link-share-empty-icon"><i class="fa fa-share-alt"></i></div>
                            <p class="link-share-empty-title">该文件尚未被分享</p>
                            <p class="link-share-empty-desc"><?php echo $is_mine ? '开启文件直链或普通链接后，可在此处复制对应链接。' : '该文件暂无公开分享链接。'; ?></p>
                            <?php if($is_mine){ ?><span class="link-share-empty-action"><i class="fa fa-sliders"></i><span>设置分享</span></span><?php } ?>
                        </div>
                        <?php } else { ?>
                        <?php if($directShareEnabled){ ?>
                        <div class="link-input-group">
                            <label for="link1">文件直链</label>
                            <input type="text" id="link1" readonly value="<?php echo htmlspecialchars($downurl_all, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo htmlspecialchars($downurl_all, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php } ?>
                        <?php if($normalShareEnabled){ ?>
                        <div class="link-input-group">
                            <label for="link2">普通链接</label>
                            <input type="text" id="link2" readonly value="<?php echo htmlspecialchars($shareLink, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo htmlspecialchars($shareLink, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php } ?>
                        <?php } ?>
                    </div>

                    <div class="tab-content-pane" id="tab-code">
                        <?php if($is_quota_exceeded){ echo '<div class="quota-error"><i class="fa fa-exclamation-triangle"></i><p>'.htmlspecialchars((string)$quota_owner['msg']).'，代码调用已失效。</p></div>'; }else{ ?>
                        <div class="link-input-group <?php echo $filetype<2?'hide':'';?>">
                            <label for="code1">播放器代码</label>
                            <input type="text" id="code1" readonly value="<?php echo isset($htmlcode2) ? $htmlcode2 : ''; ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo isset($htmlcode2) ? $htmlcode2 : ''; ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <div class="link-input-group">
                            <label for="code2">HTML 代码</label>
                            <input type="text" id="code2" readonly value="<?php echo $htmlcode; ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo $htmlcode; ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <div class="link-input-group">
                            <label for="code3">UBB 代码</label>
                            <input type="text" id="code3" readonly value="<?php echo htmlspecialchars($ubbcode, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo htmlspecialchars($ubbcode, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php } ?>
                    </div>

                    <div class="tab-content-pane" id="tab-info">
                        <div class="file-info-grid">
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-globe"></i> 上传者 IP</span>
                                <span class="value"><?php echo htmlspecialchars(preg_replace('/\d+$/','*',(string)$row['ip'])); ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-clock-o"></i> 上传时间</span>
                                <span class="value"><?php echo htmlspecialchars((string)$row['addtime']); ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-download"></i> 下载次数</span>
                                <span class="value"><?php echo intval($row['count']); ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-hdd-o"></i> 文件大小</span>
                                <span class="value"><?php echo size_format($row['size']).' ('.intval($row['size']).' 字节)'; ?></span>
                            </div>
                        </div>
                    </div>

                    <?php if($is_mine){?>
                    <div class="tab-content-pane" id="tab-manager">
                        <input type="hidden" id="hash" name="hash" value="<?php echo htmlspecialchars((string)$hash, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" id="csrf_token" name="csrf_token" value="<?php echo htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

                        <div class="manage-actions">
                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-edit"></i></div>
                                    <div class="manage-action-text">
                                        <h4>重命名</h4>
                                        <p>修改文件名称</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="rename_file(<?php echo intval($row['id']); ?>, '<?php echo htmlspecialchars((string)$row['name'], ENT_QUOTES); ?>')">改名</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-folder-open-o"></i></div>
                                    <div class="manage-action-text">
                                        <h4>移动到</h4>
                                        <p>移动文件到其他文件夹</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="move_file(<?php echo intval($row['id']); ?>)">移动</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-copy"></i></div>
                                    <div class="manage-action-text">
                                        <h4>复制到</h4>
                                        <p>复制文件到其他文件夹</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="copy_file(<?php echo intval($row['id']); ?>)">复制</button>
                            </div>

                            <?php $is_paid_file = file_payment_is_required($row); ?>
                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa <?php echo $is_paid_file ? 'fa-lock' : ($row['hide']==1?'fa-eye':'fa-eye-slash'); ?>"></i></div>
                                    <div class="manage-action-text">
                                        <h4><?php echo $is_paid_file ? '已隐藏（付费文件）' : ($row['hide']==1?'取消隐藏':'隐藏文件'); ?></h4>
                                        <p><?php echo $is_paid_file ? '付费文件不在文件广场展示，取消付费后自动恢复显示' : '在文件广场公共列表中'.($row['hide']==1?'显示':'隐藏').'该文件'; ?></p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="toggle_hide(<?php echo intval($row['id']); ?>)"<?php echo $is_paid_file ? ' disabled' : ''; ?>><?php echo $is_paid_file ? '已隐藏' : ($row['hide']==1?'显示':'隐藏'); ?></button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-lock"></i></div>
                                    <div class="manage-action-text">
                                        <h4>密码保护</h4>
                                        <p>设置或修改访问密码</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="set_password(<?php echo intval($row['id']); ?>)">设置</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-share-alt"></i></div>
                                    <div class="manage-action-text">
                                        <h4>分享设置</h4>
                                        <p>管理直链、普通链接、时效与公告</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="set_file_share(<?php echo intval($row['id']); ?>)">设置</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-yen"></i></div>
                                    <div class="manage-action-text">
                                        <h4>付费查看</h4>
                                        <p>当前：<?php echo intval($row['pay_enabled'] ?? 0) ? '¥'.number_format((float)$row['pay_price'],2).'，查看和下载需支付' : '免费'; ?></p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="set_file_price()">设置</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon danger"><i class="fa fa-trash"></i></div>
                                    <div class="manage-action-text">
                                        <h4 class="is-danger">删除文件</h4>
                                        <p>永久删除该文件</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-danger cb-btn-sm" onclick="delete_confirm()">删除</button>
                            </div>
                        </div>
                    </div>
                    <?php }?>
                </div>
            </section>
        </div>

        <aside class="fv-side">
            <section class="cb-block">
                <div class="cb-block-head">
                    <h3 class="cb-block-title"><i class="fa fa-exclamation-circle fv-side-title-icon"></i><span>温馨提示</span></h3>
                </div>
                <div class="cb-block-body fv-side-body">
                    <?php echo $conf['gg_file']; ?>
                </div>
            </section>

            <section class="cb-block hidden-xs">
                <div class="cb-block-head">
                    <h3 class="cb-block-title"><i class="fa fa-qrcode fv-side-title-icon"></i><span>手机扫码下载</span></h3>
                </div>
                <div class="cb-block-body">
                    <div class="qrcode-wrapper">
                        <div class="qrcode-pad">
                            <div id="qrcode" style="width: 180px; height: 180px;"></div>
                        </div>
                    </div>
                </div>
            </section>
        </aside>
    </div>
</div>
<?php include SYSTEM_ROOT.'footer.php';?>
<script src="assets/js/qrcode.min.js"></script>
<script>
if(typeof QRCode !== 'undefined' && document.getElementById('qrcode')){
  new QRCode(document.getElementById('qrcode'), {
    text: <?php echo json_encode($thisurl, JSON_UNESCAPED_SLASHES); ?>,
    width: 180,
    height: 180,
    correctLevel: QRCode.CorrectLevel.M
  });
}
</script>
<?php if($filetype==2){?>
<script type="text/javascript" src="https://s4.zstatic.net/ajax/libs/aplayer/1.10.1/APlayer.min.js"></script>
<script type="text/javascript">
var ap = new APlayer({
  container: document.getElementById('aplayer'),
  loop: 'none',
  theme: '#0284c7',
  audio: [{
      title: <?php echo json_encode($name, JSON_UNESCAPED_UNICODE); ?>,
      author: 'none',
      url: <?php echo json_encode($viewurl_all, JSON_UNESCAPED_SLASHES); ?>,
      cover: './assets/img/music.png',
  }]
});
</script>
<?php }elseif($filetype==3 && $row['block']==0){?>
<script type="text/javascript" src="assets/js/ckplayer.min.js"></script>
<?php $plug = ''; if($type=='m3u8'){$plug='hls.js';?><script src="https://s4.zstatic.net/ajax/libs/hls.js/1.2.4/hls.min.js"></script><?php }?>
<?php if($type=='flv'||$type=='f4v'){$plug='flv.js';?><script src="https://s4.zstatic.net/ajax/libs/flv.js/1.6.2/flv.min.js"></script><?php }?>
<script type="text/javascript">
  var videoObject = {
    container: '.videoplayer',
    plug:<?php echo json_encode($plug); ?>,
    video:<?php echo json_encode($viewurl_all, JSON_UNESCAPED_SLASHES); ?>,
    webFull:true,
  };
  var player=new ckplayer(videoObject);
</script>
<?php }?>
<div id="folder-selector-tpl" style="display:none;">
    <div style="padding: 12px;">
        <div style="margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
            <span>当前位置: <strong id="fs-current-path">/</strong></span>
            <span style="display: inline-flex; gap: 6px;">
                <button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm" onclick="loadSelectorFolder(fsCurrentParentId)">上一级</button>
                <button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm" onclick="loadSelectorFolder(0)">根目录</button>
            </span>
        </div>
        <div id="fs-tree" class="folder-tree-container"></div>
    </div>
</div>

<script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script>
<script src="https://s4.zstatic.net/ajax/libs/clipboard.js/1.7.1/clipboard.min.js"></script>
<script src="assets/js/file-tabs.js"></script>
<script>window.fileManagerReturnUrl = <?php echo json_encode($islogin2 ? 'user/disk.php' : 'tour/index.php'); ?>;</script>
<script>
var fsCurrentFolderId = 0;
var fsCurrentParentId = 0;
var fsSelectedFolderId = null;

function set_file_price(){
  layer.open({
    type: 1,
    title: '付费查看设置',
    area: ['min(92vw, 440px)', 'auto'],
    content: '<div style="padding:20px"><label for="file-price-input" style="display:block;margin-bottom:8px;font-size:13px;font-weight:600;color:var(--cb-text,#3e444a)">付费金额（元）</label><input type="number" id="file-price-input" class="form-control" min="0" max="999999.99" step="0.01" value="<?php echo number_format((float)($row['pay_price'] ?? 0), 2, '.', ''); ?>" placeholder="例如 9.90"><p style="margin:8px 0 0;font-size:12px;color:var(--cb-muted,#6c757d)">填 0 表示取消付费查看；开启后查看和下载需先付费，文件会自动隐藏且不在文件广场展示。</p></div>',
    btn: ['保存', '取消'],
    yes: function(index){
      var raw = $.trim($('#file-price-input').val());
      var price = Number(raw);
      if(raw === '' || !isFinite(price) || price < 0 || price > 999999.99){
        layer.msg('请输入 0 到 999999.99 之间的金额', {icon: 2});
        return;
      }
      var loadIndex = layer.load(2);
      $.post('ajax.php?act=setFilePrice', {hash:$('#hash').val(), price:price.toFixed(2), csrf_token:$('#csrf_token').val()}, function(res){
        layer.close(loadIndex);
        if(res.code === 0){
          layer.close(index);
          layer.msg(res.msg, {icon:1, time: 1400}, function(){ location.reload(); });
        } else {
          layer.msg(res.msg, {icon:2});
        }
      }, 'json').fail(function(){
        layer.close(loadIndex);
        layer.msg('保存失败，请检查网络后重试', {icon:2});
      });
    }
  });
}

function delete_confirm(){
  var hash = $("#hash").val();
  var csrf_token = $("#csrf_token").val();
  var confirmobj = layer.confirm('删除文件后不可恢复，确定删除吗？', {
	  btn: ['确定','取消'], icon: 0
	}, function(){
    var ii = layer.load(2);
	  $.ajax({
      type : 'POST',
      url : 'ajax.php?act=deleteFile',
      data : {hash:hash, csrf_token:csrf_token},
      dataType : 'json',
      success : function(data) {
        layer.close(ii);
        if(data.code == 0){
          layer.close(confirmobj);
          layer.msg('删除成功', {icon:1, time: 1400}, function(){window.location.href = window.fileManagerReturnUrl || "./?m=mine";});
        }else{
          layer.close(confirmobj);
          layer.msg(data.msg, {icon:2});
        }
      },
      error:function(){
        layer.close(ii);
        layer.msg('服务器错误', {icon:2});
      }
	  });
	}, function(){
	  layer.close(confirmobj);
	});
}

function rename_file(id, name) {
    layer.prompt({title: '重命名文件', value: name}, function(value, index){
        var loadIndex = layer.load(2);
        $.post('ajax.php?act=rename_file', {file_id: id, new_name: value}, function(res){
            layer.close(loadIndex);
            if(res.code == 0) {
                layer.msg('重命名成功', {icon: 1, time: 1200}, function(){
                    location.reload();
                });
            }
            else layer.msg(res.msg, {icon: 2});
            layer.close(index);
        }, 'json').fail(function(){
            layer.close(loadIndex);
            layer.msg('请求失败，请检查网络', {icon: 2});
        });
    });
}

function set_password(id) {
    var loadIndex = layer.load(2);
    $.post('ajax.php?act=get_password', {file_id: id}, function(res){
        layer.close(loadIndex);
        var oldPwdVal = '';
        if(res.code == 0 && res.password) {
            oldPwdVal = res.password;
        }

        layer.open({
             type: 1,
             title: '设置/修改密码',
             content: '<div style="padding:20px"><input type="text" id="old_pwd" class="form-control" placeholder="原密码(若无留空)" value="'+oldPwdVal+'"><br><input type="password" id="new_pwd" class="form-control" placeholder="新密码(留空则清除)"></div>',
             btn: ['确定', '取消'],
             yes: function(index){
                 var oldPwd = $('#old_pwd').val();
                 var newPwd = $('#new_pwd').val();
                 var saveLoadIndex = layer.load(2);
                 $.post('ajax.php?act=set_password', {file_id: id, password: newPwd, old_password: oldPwd}, function(res){
                     layer.close(saveLoadIndex);
                     if(res.code == 0) { layer.close(index); layer.msg('密码设置成功', {icon: 1, time: 1200}); }
                     else layer.msg(res.msg, {icon: 2});
                 }, 'json').fail(function(){
                     layer.close(saveLoadIndex);
                     layer.msg('请求失败，请检查网络', {icon: 2});
                 });
             }
         });
    }, 'json').fail(function(){
        layer.close(loadIndex);
        layer.msg('请求失败，请检查网络', {icon: 2});
    });
}

function open_share_settings_from_link(id) {
    var managerTab = document.querySelector('.file-tab[data-tab="manager"]');
    if (managerTab) managerTab.click();
    set_file_share(id);
}
function set_file_share(id) {
    var loadIndex = layer.load(2);
    $.post('ajax.php?act=get_file_share_info', {file_id: id}, function(res){
        layer.close(loadIndex);
        if(res.code != 0) { layer.msg(res.msg, {icon: 2}); return; }
        var data = res.data;
        var isMobile = window.innerWidth <= 768;
        var esc = function(value){ return $('<div>').text(value || '').html(); };
        var hasExpiry = !!data.share_expires_at;
        var expiryText = hasExpiry ? data.share_expires_at : '永久有效';
        var html = '<style>'+
            '.share-setting-box{padding:20px;max-height:calc(100vh - 160px);max-height:calc(100dvh - 160px);overflow-y:auto}.share-setting-tip{margin:0 0 16px;color:var(--cb-muted,#6c757d);font-size:13px;line-height:1.6}.share-switch-row{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0;border-bottom:1px solid var(--cb-border,#e4e7ed)}.share-switch-row:last-of-type{border-bottom:0}.share-switch-title{font-weight:600;color:var(--cb-heading,#1f2327)}.share-switch-sub{font-size:12px;color:var(--cb-muted,#6c757d);margin-top:4px}.share-pill{position:relative;width:48px;height:28px;margin:0;flex:none}.share-pill input{opacity:0;width:0;height:0}.share-pill span{position:absolute;inset:0;background:#cbd5e1;border-radius:999px;cursor:pointer;transition:.2s}.share-pill span:before{content:"";position:absolute;width:22px;height:22px;left:3px;top:3px;background:#fff;border-radius:50%;box-shadow:0 1px 3px rgba(0,0,0,.2);transition:.2s}.share-pill input:checked + span{background:#0284c7}.share-pill input:checked + span:before{transform:translateX(20px)}.share-links-preview{margin:16px 0;padding:12px 14px;border:1px solid var(--cb-border,#e4e7ed);border-radius:8px;background:var(--cb-light-bg,#f6f7f9);font-size:12px;color:var(--cb-muted,#6c757d);word-break:break-all}.share-option-section{margin-top:16px;padding:16px;border:1px solid var(--cb-border,#e4e7ed);border-radius:8px;background:var(--cb-light-bg,#f6f7f9)}.share-option-heading{display:flex;align-items:center;gap:8px;margin:0 0 10px;color:var(--cb-heading,#1f2327);font-size:14px;font-weight:600}.share-option-heading i{color:#0284c7;font-size:14px}.share-option-help{margin:8px 0 0;color:var(--cb-muted,#6c757d);font-size:12px;line-height:1.5}.share-notice-input{width:100%;min-height:96px;padding:10px 12px;resize:vertical;border:1px solid var(--cb-border-strong,#d8dde5);border-radius:6px;background:var(--cb-surface,#fff);color:var(--cb-heading,#1f2327);font-size:13px;line-height:1.6}.share-notice-input:focus{border-color:#0284c7;outline:0;box-shadow:0 0 0 3px rgba(2,132,199,.16)}' +
            '</style><div class="share-setting-box">' +
            '<p class="share-setting-tip">关闭两项后，直链、普通分享链接、文件广场和转存都会立即失效；文件仍只在您的网盘中保留。</p>' +
            '<div class="share-switch-row"><div><div class="share-switch-title">打开直链</div><div class="share-switch-sub">用于 file.php、查看、下载和播放器链接</div></div><label class="share-pill"><input id="direct_share_enabled" type="checkbox" '+(parseInt(data.direct_share_enabled,10) ? 'checked' : '')+'><span></span></label></div>' +
            '<div class="share-switch-row"><div><div class="share-switch-title">打开普通链接</div><div class="share-switch-sub">用于带分享页、公告和密码验证的链接</div></div><label class="share-pill"><input id="normal_share_enabled" type="checkbox" '+(parseInt(data.normal_share_enabled,10) ? 'checked' : '')+'><span></span></label></div>' +
            '<section class="share-option-section"><h3 class="share-option-heading"><i class="fa fa-clock-o"></i>分享链接时效</h3><select id="share_expiry" class="share-expiry-select">'+(hasExpiry ? '<option value="keep">保持至 '+esc(expiryText)+'</option>' : '')+'<option value="permanent">永久有效</option><option value="7d">7 天后失效</option><option value="30d">30 天后失效</option></select><p class="share-option-help">设置链接自动失效时间，到期后访客将无法访问。</p></section>' +
            '<div class="share-links-preview"><div>普通链接：'+esc(data.share_link || '开启普通链接并保存后生成')+'</div><div style="margin-top:6px">直链：'+esc(data.direct_link)+'</div></div>' +
            '<section class="share-option-section"><h3 class="share-option-heading"><i class="fa fa-bullhorn"></i>分享公告</h3><textarea id="share_notice" class="share-notice-input" rows="4" placeholder="输入公告内容；支持 HTML，留空则不显示">'+esc(data.share_notice)+'</textarea><p class="share-option-help">公告会显示在分享页面，可添加文字或 HTML 内容。</p></section></div>';
        layer.open({
            type: 1, title: '分享链接设置', area: isMobile ? ['92%', 'auto'] : ['540px', 'auto'], maxHeight: isMobile ? '85vh' : '80vh', content: html,
            btn: ['保存设置', '取消'], btnAlign: isMobile ? 'c' : 'r',
            success: function(layero){
                if (window.cbInitSelects) {
                    window.cbInitSelects(layero[0]);
                }
            },
            yes: function(index){
                var directEnabled = $('#direct_share_enabled').prop('checked') ? 1 : 0;
                var normalEnabled = $('#normal_share_enabled').prop('checked') ? 1 : 0;
                if(!directEnabled && !normalEnabled && !confirm('关闭后所有公开链接、文件广场展示和转存都会立即失效，仍要继续吗？')) return;
                var saveLoadIndex = layer.load(2);
                $.post('ajax.php?act=set_file_share', {
                    file_id: id, share_notice: $('#share_notice').val(), direct_share_enabled: directEnabled,
                    normal_share_enabled: normalEnabled, share_expiry: $('#share_expiry').val()
                }, function(res){
                    layer.close(saveLoadIndex);
                    if(res.code == 0) { layer.close(index); layer.msg('分享设置已保存', {icon: 1, time: 1200}, function(){ location.reload(); }); }
                    else layer.msg(res.msg, {icon: 2});
                }, 'json').fail(function(){ layer.close(saveLoadIndex); layer.msg('请求失败，请检查网络', {icon: 2}); });
            }
        });
    }, 'json').fail(function(){ layer.close(loadIndex); layer.msg('请求失败，请检查网络', {icon: 2}); });
}

function toggle_hide(id) {
    var csrf_token = $("#csrf_token").val();
    var loadIndex = layer.load(2);
    $.post('ajax.php?act=toggle_hide', {id: id, csrf_token: csrf_token}, function(res){
        layer.close(loadIndex);
        if(res.code == 0) {
            layer.msg(res.hide == 1 ? '文件已隐藏' : '文件已显示', {icon: 1, time: 1200}, function(){
                location.reload();
            });
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json').fail(function(){
        layer.close(loadIndex);
        layer.msg('请求失败，请检查网络', {icon: 2});
    });
}

function move_file(id) {
    openFolderSelector(function(targetId){
         var loadIndex = layer.load(2);
         $.post('ajax.php?act=move', {target_id: targetId, file_ids: [id]}, function(res){
             layer.close(loadIndex);
             if(res.code == 0) {
                 layer.msg('移动成功', {icon: 1, time: 1200}, function(){
                     location.reload();
                 });
             }
             else layer.msg(res.msg, {icon: 2});
         }, 'json').fail(function(){
             layer.close(loadIndex);
             layer.msg('请求失败，请检查网络', {icon: 2});
         });
    });
}

function copy_file(id) {
    openFolderSelector(function(targetId){
         var loadIndex = layer.load(2);
         $.post('ajax.php?act=batch_copy', {file_ids: [id], target_id: targetId}, function(res){
             layer.close(loadIndex);
             if(res.code == 0) { layer.msg('复制成功', {icon: 1, time: 1200}); }
             else layer.msg(res.msg, {icon: 2});
         }, 'json').fail(function(){
             layer.close(loadIndex);
             layer.msg('请求失败，请检查网络', {icon: 2});
         });
    });
}

function openFolderSelector(callback) {
    fsSelectedFolderId = null;
    fsCurrentFolderId = 0;

    layer.open({
        type: 1,
        title: '选择目标文件夹',
        area: ['300px', '400px'],
        content: $('#folder-selector-tpl').html(),
        btn: ['确定', '取消'],
        success: function(){
            loadSelectorFolder(0);
        },
        yes: function(index){
            if (fsSelectedFolderId === null) {
                layer.msg('请选择一个文件夹', {icon: 2});
                return;
            }
            callback(fsSelectedFolderId);
            layer.close(index);
        }
    });
}

function loadSelectorFolder(folderId) {
    fsCurrentFolderId = folderId;
    var $container = $('.layui-layer-content');
    $container.find('#fs-tree').html('<div style="text-align:center;padding:10px;"><i class="fa fa-spinner fa-spin"></i> 加载中...</div>');

    $.get('ajax.php', {act: 'list', parent_id: folderId}, function(res) {
        if(res.code == 0) {
            var pathStr = '/';
            if (res.path && res.path.length > 0) {
                pathStr = '';
                res.path.forEach(function(p){ pathStr += '/' + p.name; });
            }
            if (res.path && res.path.length > 0) {
                var current = res.path[res.path.length-1];
                fsCurrentParentId = current.parent_id;
            } else {
                fsCurrentParentId = 0;
            }

            $container.find('#fs-current-path').text(pathStr);
            $container.find('button[onclick*="loadSelectorFolder(fsCurrentParentId)"]').attr('onclick', 'loadSelectorFolder('+fsCurrentParentId+')');

            var html = '';
            html += '<div class="folder-tree-item" onclick="selectFsItem('+folderId+', this)">';
            html += '<i class="fa fa-folder-open"></i> . (当前文件夹)';
            html += '</div>';

            if(res.folders) {
                res.folders.forEach(function(f) {
                    html += '<div class="folder-tree-item" onclick="selectFsItem('+f.folder_id+', this)" ondblclick="loadSelectorFolder('+f.folder_id+')">';
                    html += '<i class="fa fa-folder"></i> '+f.name;
                    html += '<button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm pull-right" onclick="event.stopPropagation();loadSelectorFolder('+f.folder_id+')">进入</button>';
                    html += '</div>';
                });
            }
            $container.find('#fs-tree').html(html);
        } else {
            $container.find('#fs-tree').html('<div class="text-danger">加载失败</div>');
        }
    }, 'json');
}

function selectFsItem(folderId, elem) {
    $('.folder-tree-item').removeClass('selected');
    $(elem).addClass('selected');
    fsSelectedFolderId = folderId;
}

$(document).ready(function(){
  var clipboard = new Clipboard('.btn-copy');
  clipboard.on('success', function () {
    layer.msg('复制成功！', {icon: 1});
  });
  clipboard.on('error', function () {
    layer.msg('复制失败，请长按链接后手动复制', {icon: 2});
  });
});
</script>
</body>
</html>
