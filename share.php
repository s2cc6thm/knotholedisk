<?php
$nosession = false;
include("./includes/common.php");

$share_key = isset($_GET['key']) ? trim($_GET['key']) : '';
$pwd = isset($_GET['pwd']) ? trim($_GET['pwd']) : '';

if (empty($share_key)) {
    render_status_page([
        'code' => 400,
        'badge' => '400',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '分享链接无效',
        'message' => '缺少有效的分享标识，请检查链接是否完整。',
    ]);
}

$row = $DB->getRow("SELECT * FROM pre_file WHERE share_key = :share_key AND lifecycle_status='active' LIMIT 1", [':share_key' => $share_key]);

if (!$row) {
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '分享文件不存在',
        'message' => '该分享链接已失效，或对应文件已被删除。',
    ]);
}

if ($row['block'] >= 1) {
    render_status_page([
        'code' => 403,
        'badge' => '403',
        'tone' => 'danger',
        'icon' => 'fa-ban',
        'title' => '文件已被屏蔽',
        'message' => '该文件因违规或安全原因已被管理员屏蔽，无法继续访问。',
    ]);
}

$is_owner = false;
if ($islogin2 && $row['uid'] == $uid) {
    $is_owner = true;
} elseif (!$islogin2 && ((isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) && strtotime($row['addtime']) > strtotime("-7 days")) {
    $is_owner = true;
}

if (!$is_owner && !file_share_access_allowed($row, false, 'normal')) {
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '分享链接已失效',
        'message' => '文件所有者已关闭该普通分享链接，或链接已超过有效期。',
    ]);
}
 
$need_pwd = !empty($row['pwd']) && !$is_owner;
$session_key = 'share_pwd_' . $share_key;

if ($need_pwd) {
    if (!empty($pwd)) {
        $info = password_get_info($row['pwd']);
        if ($info['algo'] != 0) {
            $pwd_verified = password_verify($pwd, $row['pwd']);
        } else {
            $pwd_verified = ($row['pwd'] === $pwd);
        }
        if ($pwd_verified) {
            $_SESSION[$session_key] = true;
        }
    } else {
        $pwd_verified = isset($_SESSION[$session_key]) && $_SESSION[$session_key] === true;
    }
} else {
    $pwd_verified = true;
}

if ($pwd_verified) file_share_grant_normal_access($row);

if ($pwd_verified && file_payment_is_required($row) && !file_payment_has_access($row, $uid)) {
    header('Location: file_pay.php?hash='.rawurlencode($row['hash']));
    exit;
}

 
if ($pwd_verified && !$is_owner) {
    $DB->exec("UPDATE pre_file SET share_count = share_count + 1 WHERE id = :id", [':id' => $row['id']]);
}

 
if ($pwd_verified && !empty($pwd) && $need_pwd) {
    header("Location: " . $siteurl . "share.php?key=" . $share_key);
    exit;
}

$name = $row['name'];
$type = $row['type'];
$size = $row['size'];
$hash = $row['hash'];
$addtime = $row['addtime'];
$count = $row['count'];
$share_count = $row['share_count'];
$share_notice = !empty($row['share_notice']) ? $row['share_notice'] : '';
$share_notice_html = \lib\HtmlSanitizer::sanitize((string) $share_notice);

 
$downurl = 'down.php?hash=' . $hash;
$viewurl = 'view.php?hash=' . $hash . '.' . $type;

 
$pwd_param = $pwd_verified && !empty($pwd) ? '&pwd=' . rawurlencode($pwd) : '';
$downurl_full = $siteurl . $downurl . $pwd_param;
$viewurl_full = $siteurl . $viewurl . $pwd_param;

 
$view_type = get_view_type($type);

 
$file_icon = type_to_icon($type);

$size_formatted = size_format($size);

$title = '文件分享 - ' . $conf['title'];
include SYSTEM_ROOT . 'header.php';
?>
<link rel="stylesheet" href="assets/css/share.css?v=1">

<div class="share-page">
    <div class="share-container<?php echo $need_pwd && !$pwd_verified ? ' share-container-locked' : ''; ?>">
        <header class="share-brand">
            <?php $shareBrandIcon = trim((string)($conf['site_icon'] ?? '')); ?>
            <?php if($shareBrandIcon !== ''): ?><span class="share-brand-mark"><i class="fa <?php echo htmlspecialchars($shareBrandIcon); ?>"></i></span><?php endif; ?>
            <div>
                <h1><?php echo htmlspecialchars($conf['title']); ?></h1>
                <p>安全、快速的文件分享服务</p>
            </div>
        </header>

        <div class="share-card">
            <?php if ($need_pwd && !$pwd_verified): ?>
            <div class="share-body">
                <div class="share-auth">
                    <span class="share-auth-icon"><i class="fa fa-lock"></i></span>
                    <h2>文件受密码保护</h2>
                    <p>请输入访问密码以查看文件</p>
                    <form class="share-password-form" method="get" action="">
                        <input type="hidden" name="key" value="<?php echo htmlspecialchars($share_key); ?>">
                        <input type="password" name="pwd" placeholder="请输入密码" required autofocus>
                        <button type="submit" class="cb-btn cb-btn-alt-primary">
                            <i class="fa fa-unlock"></i> 验证密码
                        </button>
                    </form>
                    <?php if (!empty($pwd)): ?>
                    <div class="share-password-error">
                        <i class="fa fa-exclamation-circle"></i> 密码错误，请重试
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <div class="share-body">
                <div class="share-file-hero">
                    <?php $fileTone = file_type_tone($type); ?>
                    <div class="file-icon-wrapper file-icon-tone is-<?php echo $fileTone; ?>">
                        <i class="fa <?php echo $file_icon; ?>"></i>
                    </div>
                    <div class="share-file-info">
                        <span class="share-eyebrow"><i class="fa fa-share-alt"></i> 文件分享</span>
                        <h1><?php echo htmlspecialchars($name); ?></h1>
                        <div class="share-meta">
                            <span class="share-meta-pill"><i class="fa fa-hdd-o"></i><?php echo $size_formatted; ?></span>
                            <span class="share-meta-pill"><i class="fa fa-file-o"></i><?php echo strtoupper(htmlspecialchars((string)$type)); ?></span>
                            <span class="share-meta-pill"><i class="fa fa-clock-o"></i><?php echo htmlspecialchars((string)$addtime); ?></span>
                        </div>
                    </div>
                </div>

                <?php if (!empty($share_notice)): ?>
                <div class="share-notice">
                    <span class="share-notice-icon"><i class="fa fa-bullhorn"></i></span>
                    <div class="share-notice-body">
                        <strong>分享者公告</strong>
                        <div class="share-notice-content"><?php echo $share_notice_html; ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($view_type == 'image'): ?>
                <div class="share-preview">
                    <img src="<?php echo $viewurl_full; ?>" alt="<?php echo htmlspecialchars($name); ?>">
                </div>
                <?php elseif ($view_type == 'audio'): ?>
                <div class="share-preview">
                    <audio controls preload="metadata">
                        <source src="<?php echo $viewurl_full; ?>" type="audio/<?php echo $type; ?>">
                        您的浏览器不支持音频播放
                    </audio>
                </div>
                <?php elseif ($view_type == 'video' && $row['block'] == 0): ?>
                <div class="share-preview">
                    <video controls preload="metadata">
                        <source src="<?php echo $viewurl_full; ?>" type="video/<?php echo $type; ?>">
                        您的浏览器不支持视频播放
                    </video>
                </div>
                <?php endif; ?>

                <div class="share-actions">
                    <a href="<?php echo $downurl_full; ?>" class="cb-btn cb-btn-alt-primary" target="_blank">
                        <i class="fa fa-download"></i> 下载文件
                    </a>
                    <?php if ($view_type == 'image'): ?>
                    <a href="<?php echo $viewurl_full; ?>" class="cb-btn cb-btn-alt-secondary" target="_blank">
                        <i class="fa fa-eye"></i> 查看原图
                    </a>
                    <?php elseif ($view_type == 'office'): ?>
                    <a href="https://view.officeapps.live.com/op/view.aspx?src=<?php echo rawurlencode($downurl_full); ?>" class="cb-btn cb-btn-alt-secondary" target="_blank">
                        <i class="fa fa-eye"></i> 在线预览
                    </a>
                    <?php endif; ?>
                </div>

                <div class="share-stats">
                    <div class="share-stat">
                        <strong><?php echo $count; ?></strong>
                        <span><i class="fa fa-download"></i>下载次数</span>
                    </div>
                    <div class="share-stat">
                        <strong><?php echo $share_count; ?></strong>
                        <span><i class="fa fa-eye"></i>页面访问</span>
                    </div>
                    <div class="share-stat">
                        <strong><?php echo $size_formatted; ?></strong>
                        <span><i class="fa fa-hdd-o"></i>文件大小</span>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <p class="share-footnote">
            <i class="fa fa-shield"></i>
            <span>该文件由用户分享，本站不对文件内容负责</span>
        </p>
    </div>
</div>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
</body>
</html>
