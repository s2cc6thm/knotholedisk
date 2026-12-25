<?php
include('../includes/common.php');
$title = '游客中心 - ' . $conf['title'];
$guestIds = get_guest_file_ids();
$sessionIds = (isset($_SESSION['fileids']) && count($_SESSION['fileids']) > 0) ? $_SESSION['fileids'] : [];
$mergeIds = array_values(array_unique(array_merge($guestIds, $sessionIds)));
$guestToken = get_guest_token();
$where = '1=2';
$bind = [];
if (count($mergeIds) > 0) {
    $ids = implode(',', array_map('intval', array_reverse($mergeIds)));
    if ($guestToken) {
        $where = "(id IN ($ids) OR guest_token = :guest_token)";
        $bind[':guest_token'] = $guestToken;
    } else {
        $where = "id IN ($ids)";
    }
} elseif ($guestToken) {
    $where = "guest_token = :guest_token";
    $bind[':guest_token'] = $guestToken;
}
$files = $DB->getAll("SELECT id,name,type,size,hash,addtime,count FROM pre_file WHERE {$where} ORDER BY id DESC LIMIT 20", $bind);
$fileCount = count($files);
$guestTotal = (int) $DB->getColumn("SELECT COUNT(*) FROM pre_file WHERE {$where}", $bind);

include SYSTEM_ROOT . 'header.php';
?>
<link rel="stylesheet" href="../assets/css/tour-index.css?v=1">

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-earth" style="top: 16%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-corporate" style="top: 32%; left: 80%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-warning" style="top: 72%; left: 88%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-user-secret"></i> 临时托管空间</span>
            <h1>游客中心</h1>
            <p>当前浏览器上传的临时文件会自动保存在这里。</p>
        </div>
    </div>
</section>

<div class="cb-content" id="guest-files">
    <div class="tour-subbar">
        <nav class="tour-tabs" aria-label="游客中心切换">
            <a class="cb-btn cb-btn-alt-primary" href="index.php"><i class="fa fa-folder-open-o cb-icon-muted"></i><span>我的文件</span></a>
            <a class="cb-btn cb-btn-alt-secondary" href="notice.php"><i class="fa fa-bullhorn cb-icon-muted"></i><span>使用说明</span></a>
        </nav>
        <?php if(!empty($conf['userlogin']) && !$islogin2): ?>
        <a class="cb-btn cb-btn-alt-secondary" href="../user/login.php"><i class="fa fa-sign-in cb-icon-muted"></i><span>登录</span></a>
        <?php endif; ?>
    </div>

    <section class="cb-block">
        <div class="cb-block-head">
            <h2 class="cb-block-title"><i class="fa fa-files-o" style="color:var(--cb-primary)"></i><span>本设备上传的文件</span></h2>
            <span class="ol-chip"><?php echo $fileCount; ?> 个文件</span>
        </div>

        <?php if($files){ ?>
        <div class="ol-list">
            <?php foreach($files as $file){ ?>
            <div class="ol-row">
                <?php echo file_tone_icon_html($file['type'], 'ol-row-icon'); ?>
                <div class="ol-row-main">
                    <a class="ol-row-title" href="../file.php?hash=<?php echo htmlspecialchars((string)$file['hash']); ?>" title="<?php echo htmlspecialchars((string)$file['name']); ?>"><?php echo htmlspecialchars((string)$file['name']); ?></a>
                    <div class="ol-row-meta">
                        <span><?php echo size_format($file['size']); ?></span>
                        <span class="ol-dot"></span>
                        <span>下载 <?php echo (int)$file['count']; ?> 次</span>
                        <span class="ol-dot"></span>
                        <span><?php echo htmlspecialchars((string)$file['addtime']); ?></span>
                    </div>
                </div>
                <div class="ol-row-actions">
                    <a class="ol-row-action" href="../down.php?hash=<?php echo htmlspecialchars((string)$file['hash']); ?>"><i class="fa fa-download"></i><span class="ol-row-label">下载</span></a>
                    <a class="ol-row-action" href="../file.php?hash=<?php echo htmlspecialchars((string)$file['hash']); ?>"><i class="fa fa-eye"></i><span class="ol-row-label">查看</span></a>
                </div>
            </div>
            <?php } ?>
        </div>
        <div class="ol-foot">
            <span>仅在当前浏览器保留访问记录</span>
            <a class="cb-btn cb-btn-alt-primary cb-btn-sm" href="../upload.php"><i class="fa fa-plus cb-icon-muted"></i><span>上传文件</span></a>
        </div>
        <?php } else { ?>
        <div class="ol-empty">
            <div class="ol-empty-icon"><i class="fa fa-cloud-upload"></i></div>
            <h3>当前设备还没有上传文件</h3>
            <p>无需注册账号即可立即上传文件并生成分享链接，上传记录会自动保存在当前浏览器。</p>
            <a class="cb-btn cb-btn-alt-primary" href="../upload.php"><i class="fa fa-cloud-upload cb-icon-muted"></i><span>上传文件</span></a>
        </div>
        <?php } ?>
    </section>
</div>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
</body>
</html>
