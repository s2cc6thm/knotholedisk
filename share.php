<?php
$nosession = false;
include("./includes/common.php");

$share_key = isset($_GET['key']) ? trim($_GET['key']) : '';
$pwd = isset($_GET['pwd']) ? trim($_GET['pwd']) : '';

if (empty($share_key)) {
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><title>分享链接无效</title></head><body style="text-align:center;padding:50px;"><h2>分享链接无效</h2><p>请检查链接是否正确</p></body></html>');
}

 
$row = $DB->getRow("SELECT * FROM pre_file WHERE share_key = :share_key AND lifecycle_status='active' LIMIT 1", [':share_key' => $share_key]);

if (!$row) {
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><title>分享文件不存在</title></head><body style="text-align:center;padding:50px;"><h2>分享文件不存在</h2><p>该分享链接已失效或文件已被删除</p></body></html>');
}

 
if ($row['block'] >= 1) {
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><title>文件已被屏蔽</title></head><body style="text-align:center;padding:50px;"><h2>文件已被屏蔽</h2><p>该文件因违规已被管理员屏蔽</p></body></html>');
}

 
$is_owner = false;
if ($islogin2 && $row['uid'] == $uid) {
    $is_owner = true;
} elseif (!$islogin2 && ((isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) && strtotime($row['addtime']) > strtotime("-7 days")) {
    $is_owner = true;
}

if (!$is_owner && !file_share_access_allowed($row, false, 'normal')) {
    http_response_code(404);
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><title>分享链接已失效</title></head><body style="text-align:center;padding:50px;font-family:Arial"><h2>分享链接已失效</h2><p>文件所有者已关闭该普通分享链接，或链接已到期。</p></body></html>');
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
<style>
.share-page {
    position: relative;
    min-height: 60vh;
    padding: 40px 24px 64px;
    background:
        radial-gradient(680px 320px at 10% -10%, var(--cb-primary-tint), transparent 70%),
        radial-gradient(560px 300px at 92% 0%, var(--cb-elegance-soft), transparent 72%);
}

.share-container {
    width: 100%;
    max-width: 840px;
    margin: 0 auto;
}

.share-container-locked {
    max-width: 540px;
}

.share-brand {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
    margin-bottom: 24px;
    text-align: center;
}

.share-brand-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 52px;
    height: 52px;
    border-radius: 16px;
    background: linear-gradient(135deg, #0284c7, #0369a1);
    color: #ffffff;
    font-size: 22px;
    box-shadow: 0 14px 30px -16px rgba(2, 132, 199, 0.75);
}

.share-brand h1 {
    margin: 0;
    font-size: 22px;
    font-weight: 700;
    line-height: 1.3;
    color: var(--cb-heading);
}

.share-brand p {
    margin: 0;
    font-size: 13px;
    color: var(--cb-muted);
}

.share-card {
    border: 1px solid var(--cb-border);
    border-radius: 20px;
    background: var(--cb-surface);
    box-shadow: 0 26px 60px -38px rgba(15, 23, 42, 0.5);
    overflow: hidden;
}

.share-body {
    padding: 28px;
}

.share-file-hero {
    display: flex;
    align-items: center;
    gap: 18px;
}

.file-icon-wrapper {
    width: 72px;
    height: 72px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 18px;
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 28px;
}

.file-icon-tone.is-image {
    background: var(--cb-corporate-soft);
    color: var(--cb-primary-dark);
}

.file-icon-tone.is-video {
    background: var(--cb-elegance-soft);
    color: var(--cb-elegance);
}

.file-icon-tone.is-audio {
    background: var(--cb-pulse-soft);
    color: var(--cb-pulse);
}

.file-icon-tone.is-pdf {
    background: var(--cb-danger-soft);
    color: var(--cb-danger-ink);
}

.file-icon-tone.is-word,
.file-icon-tone.is-windows {
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
}

.file-icon-tone.is-excel,
.file-icon-tone.is-android {
    background: var(--cb-success-soft);
    color: var(--cb-success);
}

.file-icon-tone.is-ppt,
.file-icon-tone.is-archive,
.file-icon-tone.is-linux {
    background: var(--cb-warning-soft);
    color: var(--cb-warning);
}

.file-icon-tone.is-code {
    background: var(--cb-elegance-soft);
    color: var(--cb-elegance);
}

.file-icon-tone.is-text,
.file-icon-tone.is-apple {
    background: var(--cb-light-bg);
    color: var(--cb-text);
}

.share-file-info {
    min-width: 0;
    flex: 1;
}

.share-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 24px;
    padding: 0 10px;
    border-radius: 999px;
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 12px;
    font-weight: 700;
}

.share-file-info h1 {
    margin: 8px 0 0;
    font-size: 21px;
    font-weight: 700;
    line-height: 1.35;
    color: var(--cb-heading);
    word-break: break-word;
}

.share-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 12px;
}

.share-meta-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 28px;
    padding: 0 10px;
    border: 1px solid var(--cb-border);
    border-radius: 999px;
    background: var(--cb-light-bg);
    color: var(--cb-text);
    font-size: 12.5px;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
}

.share-meta-pill i {
    font-size: 12px;
    color: var(--cb-primary);
}

.share-notice {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-top: 20px;
    padding: 14px 16px;
    border: 1px solid var(--cb-border);
    border-radius: 12px;
    background: var(--cb-light-bg);
}

.share-notice-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    flex: none;
    border-radius: 9px;
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 13px;
}

.share-notice-body {
    min-width: 0;
    flex: 1;
}

.share-notice-body strong {
    display: block;
    font-size: 12.5px;
    font-weight: 700;
    color: var(--cb-heading);
}

.share-notice-content {
    margin-top: 4px;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--cb-text);
    word-break: break-word;
}

.share-preview {
    margin-top: 20px;
    padding: 18px;
    border: 1px solid var(--cb-border);
    border-radius: 14px;
    background: var(--cb-light-bg);
    text-align: center;
}

.share-preview img {
    max-width: 100%;
    max-height: 420px;
    border-radius: 10px;
    box-shadow: var(--cb-shadow-md);
}

.share-preview audio,
.share-preview video {
    width: 100%;
    max-height: 420px;
    border-radius: 10px;
}

.share-actions {
    display: flex;
    gap: 12px;
    margin-top: 22px;
}

.share-actions .cb-btn {
    flex: 1 1 180px;
    min-height: 48px;
    border-radius: 12px;
    font-size: 15px;
}

.share-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-top: 22px;
    padding-top: 20px;
    border-top: 1px solid var(--cb-border);
}

.share-stat {
    padding: 12px 8px;
    border: 1px solid var(--cb-border);
    border-radius: 12px;
    background: var(--cb-light-bg);
    text-align: center;
}

.share-stat strong {
    display: block;
    font-size: 18px;
    font-weight: 700;
    line-height: 1.3;
    color: var(--cb-heading);
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.share-stat span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 4px;
    font-size: 12px;
    color: var(--cb-muted);
}

.share-stat span i {
    font-size: 11px;
    color: var(--cb-primary);
}

.share-auth {
    max-width: 420px;
    margin: 0 auto;
    padding: 16px 0 8px;
    text-align: center;
}

.share-auth-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 64px;
    height: 64px;
    margin-bottom: 16px;
    border-radius: 18px;
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 24px;
}

.share-auth h2 {
    display: block;
    margin: 0 0 8px;
    font-size: 20px;
    font-weight: 700;
    color: var(--cb-heading);
}

.share-auth p {
    margin: 0 0 20px;
    font-size: 14px;
    line-height: 1.6;
    color: var(--cb-muted);
}

.share-password-form {
    display: grid;
    gap: 12px;
    max-width: 360px;
    margin: 0 auto;
}

.share-password-form input {
    width: 100%;
    height: 48px;
    padding: 0 14px;
    border: 1px solid var(--cb-border-strong);
    border-radius: 12px;
    background: var(--cb-surface);
    color: var(--cb-heading);
    font-family: inherit;
    font-size: 15px;
    outline: none;
    transition: border-color 0.15s, box-shadow 0.15s;
}

.share-password-form input::placeholder {
    color: var(--cb-subtle);
}

.share-password-form input:focus {
    border-color: var(--cb-primary);
    box-shadow: 0 0 0 3px var(--cb-primary-tint);
}

.share-password-form .cb-btn {
    width: 100%;
    min-height: 46px;
    border-radius: 12px;
}

.share-password-error {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin-top: 12px;
    font-size: 13px;
    color: var(--cb-danger);
}

.share-footnote {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin: 18px 0 0;
    font-size: 12px;
    line-height: 1.6;
    color: var(--cb-muted);
    text-align: center;
}

.share-footnote i {
    color: var(--cb-primary);
}

@media (max-width: 760px) {
    .share-page {
        padding: 24px 14px 44px;
    }

    .share-brand {
        margin-bottom: 18px;
    }

    .share-brand h1 {
        font-size: 20px;
    }

    .share-body {
        padding: 18px;
    }

    .share-file-hero {
        align-items: flex-start;
        gap: 14px;
    }

    .file-icon-wrapper {
        width: 56px;
        height: 56px;
        border-radius: 14px;
        font-size: 22px;
    }

    .share-file-info h1 {
        font-size: 18px;
    }

    .share-preview {
        padding: 12px;
    }

    .share-actions {
        flex-direction: column;
        gap: 10px;
    }

    .share-actions .cb-btn {
        flex: none;
        width: 100%;
    }

    .share-stats {
        gap: 8px;
    }

    .share-stat {
        padding: 10px 4px;
    }

    .share-stat strong {
        font-size: 15px;
    }

    .share-stat span {
        font-size: 11px;
    }

    .share-auth {
        padding: 8px 0 4px;
    }
}
</style>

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
                        <div class="share-notice-content"><?php echo $share_notice; ?></div>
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
