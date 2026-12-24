<?php
if (version_compare(PHP_VERSION, '7.1.0', '<')) {
    die('require PHP >= 7.1 !');
}
include("./includes/common.php");

$title = '文件广场 - ' . $conf['title'];
$htext = '文件广场';
$sql = " hide=0 AND lifecycle_status='active' AND COALESCE(direct_share_enabled,0)=1 AND (share_expires_at IS NULL OR share_expires_at > NOW()) AND NOT (COALESCE(pay_enabled,0)=1 AND COALESCE(pay_price,0)>0)";
$link = '';
$params = [];
$kw = isset($_GET['kw']) ? trim((string) $_GET['kw']) : null;
if ($conf['filesearch'] == 1 && $kw) {
    $sql .= " AND name LIKE :kw";
    $params[':kw'] = '%' . $kw . '%';
    $link .= '&kw=' . rawurlencode($kw);
}

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$pagesize = 20;
$offset = ($page - 1) * $pagesize;

$numrows = (int) $DB->getColumn("SELECT COUNT(*) FROM pre_file WHERE {$sql}", $params);
$pages = max(1, (int) ceil($numrows / $pagesize));
if ($page > $pages) {
    $page = $pages;
}

$rs = $DB->query("SELECT * FROM pre_file WHERE {$sql} ORDER BY id DESC LIMIT {$offset}, {$pagesize}", $params);

include SYSTEM_ROOT.'header.php';
?>
<style>
.sq-toolbar {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 8px;
    padding: 16px 20px;
    border-bottom: 1px solid var(--cb-border);
    background-color: var(--cb-light-bg);
}

.sq-search-form {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 8px;
    flex: 1;
    min-width: 0;
}

.sq-search-input-wrap {
    position: relative;
    flex: 1;
    min-width: 0;
}

.sq-search-input-wrap i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--cb-muted);
    font-size: 14px;
    pointer-events: none;
}

.sq-search-input {
    width: 100%;
    height: 44px;
    padding: 0 12px 0 38px;
    border: 1px solid var(--cb-border-strong);
    border-radius: var(--cb-radius-sm);
    background-color: var(--cb-surface);
    color: var(--cb-heading);
    font-family: inherit;
    font-size: 14px;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.sq-search-input:focus {
    border-color: var(--cb-primary);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
}

@media (max-width: 639.98px) {
    .sq-toolbar {
        padding: 12px 16px;
    }

    .sq-toolbar .cb-btn {
        padding: 0 12px;
        font-size: 13px;
    }
}
</style>

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 8%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 30%; left: 78%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 68%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-th-large"></i> 公共文件索引</span>
            <h1><?php echo htmlspecialchars($htext); ?></h1>
            <p><?php echo isset($_GET['m']) ? '公开文件广场' : '浏览站内公开分享的文件，支持关键词检索、在线预览与直接下载。'; ?></p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip"><b><?php echo $numrows; ?></b> 个公开文件</span>
        </div>
    </div>
</section>

<div class="cb-content">
    <section class="cb-block">
        <?php if($conf['filesearch'] == 1){ ?>
        <div class="sq-toolbar">
            <form class="sq-search-form" action="square.php" method="GET">
                <?php if(isset($_GET['m'])){ ?><input name="m" type="hidden" value="<?php echo htmlspecialchars((string)$_GET['m']); ?>"><?php } ?>
                <div class="sq-search-input-wrap">
                    <i class="fa fa-search"></i>
                    <input class="sq-search-input" name="kw" type="search" placeholder="输入文件名关键词搜索…" value="<?php echo htmlspecialchars((string)$kw, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <button type="submit" class="cb-btn cb-btn-alt-primary">搜索</button>
                <?php if($kw){ ?>
                <a class="cb-btn cb-btn-alt-secondary" href="square.php">清除</a>
                <?php } ?>
            </form>
        </div>
        <?php } ?>

        <div class="ol-list">
<?php
if ($rs) {
    while ($res = $rs->fetch()) {
        $fileurl = './down.php?hash=' . $res['hash'];
        $viewurl = './file.php?hash=' . $res['hash'] . '&from=square';

        $is_quota_exceeded = false;
        if ($res['uid'] > 0) {
            $userrow_owner = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $res['uid']]);
            if ($userrow_owner) {
                $is_owner = ($islogin2 && $res['uid'] == $uid);
                $quota_owner = check_user_quota($userrow_owner, $is_owner);
                if ($quota_owner['code'] !== 0 && !$is_owner) {
                    $is_quota_exceeded = true;
                }
            }
        }
?>
            <div class="ol-row">
                <?php echo file_tone_icon_html($res['type'], 'ol-row-icon'); ?>
                <div class="ol-row-main">
                    <a class="ol-row-title" href="<?php echo $viewurl; ?>" title="<?php echo htmlspecialchars((string)$res['name']); ?>"><?php echo htmlspecialchars((string)$res['name']); ?></a>
                    <div class="ol-row-meta">
                        <span><?php echo size_format($res['size']); ?></span>
                        <span class="ol-dot"></span>
                        <span><?php echo $res['type'] ? htmlspecialchars((string)$res['type']) : 'file'; ?></span>
                        <span class="ol-dot"></span>
                        <span><?php echo htmlspecialchars((string)$res['addtime']); ?></span>
                    </div>
                </div>
                <div class="ol-row-actions">
                    <?php if($is_quota_exceeded){ ?>
                    <span class="ol-chip"><i class="fa fa-exclamation-circle"></i> 已超限</span>
                    <a class="ol-row-action" href="<?php echo $viewurl; ?>"><i class="fa fa-eye"></i><span class="ol-row-label">查看</span></a>
                    <?php }else{ ?>
                    <a class="ol-row-action" href="<?php echo $fileurl; ?>"><i class="fa fa-download"></i><span class="ol-row-label">下载</span></a>
                    <a class="ol-row-action" href="<?php echo $viewurl; ?>"><i class="fa fa-eye"></i><span class="ol-row-label">查看</span></a>
                    <?php } ?>
                </div>
            </div>
<?php
    }
}
if ($numrows === 0) {
?>
            <div class="ol-empty">
                <div class="ol-empty-icon"><i class="fa <?php echo $kw ? 'fa-search' : 'fa-folder-open-o'; ?>"></i></div>
                <h3><?php echo $kw ? '没有找到匹配的公开文件' : '文件广场暂无公开文件'; ?></h3>
                <p><?php echo $kw ? '尝试更换关键词，或清除筛选条件浏览全部公开文件。' : '上传文件并勾选公开显示后，即可在这里展示给所有访客。'; ?></p>
                <?php if($kw){ ?>
                <a class="cb-btn cb-btn-alt-secondary" href="square.php"><i class="fa fa-undo"></i><span>查看全部文件</span></a>
                <?php }else{ ?>
                <a class="cb-btn cb-btn-alt-primary" href="upload.php"><i class="fa fa-cloud-upload cb-icon-muted"></i><span>上传文件</span></a>
                <?php } ?>
            </div>
<?php } ?>
        </div>

        <div class="ol-foot">
            <span>共 <b><?php echo $numrows; ?></b> 个文件<?php if($pages > 1){ ?> · 第 <b><?php echo $page; ?></b> / <?php echo $pages; ?> 页<?php } ?></span>
            <?php if($pages > 1){ ?>
            <nav class="ol-pager" aria-label="分页导航">
<?php
if ($page > 1) {
    echo '<a href="square.php?page=1' . $link . '" title="首页"><i class="fa fa-angle-double-left"></i></a>';
    echo '<a href="square.php?page=' . ($page - 1) . $link . '" title="上一页"><i class="fa fa-angle-left"></i></a>';
} else {
    echo '<span class="disabled"><i class="fa fa-angle-double-left"></i></span>';
    echo '<span class="disabled"><i class="fa fa-angle-left"></i></span>';
}

$start = $page - 3 > 1 ? $page - 3 : 1;
$end = $page + 3 < $pages ? $page + 3 : $pages;

for ($i = $start; $i < $page; $i++) {
    echo '<a href="square.php?page=' . $i . $link . '">' . $i . '</a>';
}
echo '<span class="current">' . $page . '</span>';
for ($i = $page + 1; $i <= $end; $i++) {
    echo '<a href="square.php?page=' . $i . $link . '">' . $i . '</a>';
}

if ($page < $pages) {
    echo '<a href="square.php?page=' . ($page + 1) . $link . '" title="下一页"><i class="fa fa-angle-right"></i></a>';
    echo '<a href="square.php?page=' . $pages . $link . '" title="末页"><i class="fa fa-angle-double-right"></i></a>';
} else {
    echo '<span class="disabled"><i class="fa fa-angle-right"></i></span>';
    echo '<span class="disabled"><i class="fa fa-angle-double-right"></i></span>';
}
?>
            </nav>
            <?php } ?>
        </div>
    </section>
</div>
<?php include SYSTEM_ROOT.'footer.php'; ?>
<?php if(!empty($conf['gonggao'])){ ?>
<link rel="stylesheet" href="./assets/css/announcement.css?v=4">
<script src="./assets/js/announcement.js?v=3"></script>
<script>
(function() {
    AnnouncementModal.init({
        title: '系统公告',
        content: <?php echo json_encode(htmlspecialchars_decode($conf['gonggao'], ENT_QUOTES), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        expireHours: 1
    });
})();
</script>
<?php } ?>
</body>
</html>
