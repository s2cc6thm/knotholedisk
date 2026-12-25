<?php
chdir(dirname(__DIR__));
include 'includes/common.php';
if (!$islogin2) { header('Location: login.php'); exit; }
$csrf = $_SESSION['recycle_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['recycle_csrf'] = $csrf;
$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) $flash = '请求已过期，请刷新后重试。';
    else {
        $id = intval($_POST['id'] ?? 0);
        $file = $DB->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='deleted' LIMIT 1", [':id'=>$id, ':uid'=>$uid]);
        if (!$file) $flash = '文件不存在或已被处理。';
        elseif (($_POST['action'] ?? '') === 'restore') {
            $user = $DB->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid'=>$uid]);
            $quota = check_user_quota($user, false, 'storage', intval($file['size']));
            if ($quota['code'] !== 0) $flash = '空间不足，无法恢复该文件。';
            elseif ($DB->exec("UPDATE pre_file SET lifecycle_status='active',deleted_at=NULL,purge_after=NULL WHERE id=:id AND uid=:uid AND lifecycle_status='deleted'", [':id'=>$id, ':uid'=>$uid]) !== false) {
                $DB->exec('UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid', [':size'=>intval($file['size']), ':uid'=>$uid]);
                check_and_send_quota_alert($uid, 'storage');
                business_log_event('file', $id, 'file.restored', ['hash'=>$file['hash'],'size'=>intval($file['size'])], 'user', $uid);
                $flash = '文件已恢复。';
            }
        } elseif (($_POST['action'] ?? '') === 'purge') {
            if ($DB->exec("DELETE FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='deleted'", [':id'=>$id, ':uid'=>$uid]) !== false) {
                blob_delete_physical_if_unreferenced($file['hash']);

                business_log_event('file', $id, 'file.purged', ['hash'=>$file['hash'],'size'=>intval($file['size'])], 'user', $uid);
                $flash = '文件已彻底删除。';
            }
        }
    }
}
$list = $DB->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='deleted' ORDER BY deleted_at DESC LIMIT 100", [':uid'=>$uid]);
$title = '回收站 - '.$conf['title'];
include SYSTEM_ROOT.'header.php';
?>
<link rel="stylesheet" href="../assets/css/recycle.css?v=1">

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 32%; left: 82%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-trash-o"></i> 文件恢复</span>
            <h1>回收站</h1>
            <p>删除的文件会在这里保留 30 天，期间可以恢复或彻底删除。</p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip"><b><?php echo count($list); ?></b> 个文件</span>
        </div>
    </div>
</section>

<main class="cb-content">
    <?php if($flash): ?>
    <div class="ol-alert"><i class="fa fa-info-circle"></i> <?php echo htmlspecialchars($flash); ?></div>
    <?php endif; ?>

        <section class="ol-card">
            <div class="ol-card-head">
                <span class="ol-card-icon"><i class="fa fa-trash-o"></i></span>
                <h2>已删除的文件</h2>
            </div>

            <?php if(!$list): ?>
            <div class="ol-empty">
                <div class="ol-empty-icon"><i class="fa fa-trash-o"></i></div>
                <h3>回收站是空的</h3>
                <p>在网盘里删除的文件会先进入这里，30 天后才会被清理</p>
                <a class="ol-btn ol-btn--primary" href="../disk.php"><i class="fa fa-cloud"></i> 我的网盘</a>
            </div>
            <?php else: ?>
            <div class="ol-list">
                <?php foreach($list as $file): ?>
                <div class="recycle-item">
                    <?php echo file_tone_icon_html($file['type'], 'ol-row-icon'); ?>
                    <div class="recycle-main">
                        <span class="recycle-name" title="<?php echo htmlspecialchars($file['name']); ?>"><?php echo htmlspecialchars($file['name']); ?></span>
                        <div class="recycle-meta">
                            <span><?php echo size_format($file['size']); ?></span>
                            <span class="ol-dot"></span>
                            <span>删除于 <?php echo htmlspecialchars((string)$file['deleted_at']); ?></span>
                            <span class="ol-dot"></span>
                            <span>保留至 <?php echo htmlspecialchars((string)$file['purge_after']); ?></span>
                        </div>
                    </div>
                    <form method="post" class="recycle-actions">
                        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                        <input type="hidden" name="id" value="<?php echo intval($file['id']); ?>">
                        <button class="ol-row-action" name="action" value="restore"><i class="fa fa-undo"></i><span class="ol-row-label">恢复</span></button>
                        <button class="ol-row-action ol-row-action--danger" name="action" value="purge" onclick="return confirm('彻底删除后无法恢复，确定继续？')"><i class="fa fa-trash"></i><span class="ol-row-label">彻底删除</span></button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
    </section>
</main>
<?php include SYSTEM_ROOT.'footer.php'; ?>
