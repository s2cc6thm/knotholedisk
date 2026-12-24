<?php
chdir(dirname(__DIR__));
include 'includes/common.php';
if (!$islogin2) { header('Location: login.php'); exit; }

file_share_install_schema();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = md5(uniqid('', true));
$csrfToken = $_SESSION['csrf_token'];
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!checkRefererHost() || !hash_equals($csrfToken, isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '')) {
        $flash = '请求验证失败，请刷新页面后重试。';
    } else {
        $fileId = intval(isset($_POST['file_id']) ? $_POST['file_id'] : 0);
        $channel = isset($_POST['channel']) ? $_POST['channel'] : '';
        $column = $channel === 'direct' ? 'direct_share_enabled' : ($channel === 'normal' ? 'normal_share_enabled' : '');
        if (!$column || !$fileId) {
            $flash = '参数错误。';
        } else {
            $affected = $DB->exec("UPDATE pre_file SET {$column}=0 WHERE id=:id AND uid=:uid", [':id'=>$fileId, ':uid'=>$uid]);
            $flash = $affected !== false ? ($channel === 'direct' ? '直链已关闭。' : '普通分享链接已关闭。') : '操作未完成，请稍后重试。';
        }
    }
}

$rootSiteUrl = preg_replace('#user/$#', '', $siteurl);
$files = $DB->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND (NULLIF(share_key,'') IS NOT NULL OR COALESCE(direct_share_enabled,0)=1 OR COALESCE(normal_share_enabled,0)=1) ORDER BY id DESC", [':uid'=>$uid]);
$title = '我的分享 - ' . $conf['title'];
include SYSTEM_ROOT . 'header.php';
?>
<style>
.share-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.share-summary-item {
    display: flex;
    align-items: center;
    gap: 16px;
    min-width: 0;
    padding: 16px 20px;
    background: var(--cb-surface);
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius);
    box-shadow: var(--cb-shadow);
}

.share-summary-icon {
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--cb-radius-sm);
    font-size: 18px;
}

.share-summary-icon.is-sky {
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
}

.share-summary-icon.is-corporate {
    background: var(--cb-corporate-soft);
    color: var(--cb-corporate);
}

.share-summary-icon.is-elegance {
    background: var(--cb-elegance-soft);
    color: var(--cb-elegance);
}

.share-summary-copy {
    min-width: 0;
}

.share-summary-copy span {
    display: block;
    color: var(--cb-muted);
    font-size: 13px;
}

.share-summary-copy strong {
    display: block;
    margin-top: 2px;
    color: var(--cb-heading);
    font-size: 20px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

.share-toolbar {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.share-search-wrap {
    position: relative;
    flex: 1 1 auto;
    min-width: 0;
}

.share-search-wrap i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--cb-muted);
    font-size: 14px;
    pointer-events: none;
}

.share-search {
    width: 100%;
    height: 44px;
    padding: 0 14px 0 38px;
    border: 1px solid var(--cb-border-strong);
    border-radius: var(--cb-radius-sm);
    background: var(--cb-surface);
    color: var(--cb-heading);
    font-family: inherit;
    font-size: 14px;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.share-search:focus {
    border-color: var(--cb-primary);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
}

.share-filter {
    height: 44px;
    min-width: 148px;
    padding: 0 38px 0 12px;
    border: 1px solid var(--cb-border-strong);
    border-radius: var(--cb-radius-sm);
    background: var(--cb-surface);
    color: var(--cb-heading);
}

.share-list {
    display: grid;
    gap: 16px;
}

.share-row {
    padding: 16px 20px;
    background: var(--cb-surface);
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius);
    box-shadow: var(--cb-shadow);
}

.share-row-top {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 12px;
}

.share-row-main {
    min-width: 0;
    flex: 1 1 auto;
}

.share-row-name {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 15px;
    font-weight: 700;
    color: var(--cb-heading);
}

.share-row-meta {
    margin-top: 5px;
    color: var(--cb-muted);
    font-size: 12.5px;
}

.share-manage-btn {
    width: auto;
    min-height: 36px;
    padding: 0 12px;
    white-space: nowrap;
    flex-shrink: 0;
}

.share-row-stats {
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
    margin: 14px 0 0;
}

.share-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 24px;
    color: var(--cb-muted);
    font-size: 12.5px;
    white-space: nowrap;
}

.share-chip i {
    color: var(--cb-primary);
}

.share-row-details {
    margin-top: 16px;
    border-top: 1px solid var(--cb-border);
}

.share-details-toggle {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 44px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--cb-primary-dark);
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}

.share-details-toggle i {
    transition: transform 0.15s ease;
}

.share-details-toggle[aria-expanded="true"] i {
    transform: rotate(180deg);
}

.share-details-panel {
    padding: 0 0 4px;
}

.share-links {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.share-link {
    min-width: 0;
    padding: 14px 16px;
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius-sm);
    background: var(--cb-light-bg);
}

.share-link.is-off {
    opacity: 0.74;
}

.share-link-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    color: var(--cb-heading);
    font-size: 13px;
    font-weight: 700;
}

.share-state {
    color: var(--cb-success);
    white-space: nowrap;
    flex-shrink: 0;
}

.share-state.is-off {
    color: var(--cb-danger);
}

.share-url {
    margin-top: 6px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--cb-muted);
    font-size: 12.5px;
}

.share-close-btn {
    margin-top: 12px;
    width: auto;
    min-height: 36px;
    padding: 0 14px;
    border: 0;
    border-radius: var(--cb-radius-sm);
    background: var(--cb-danger-soft);
    color: var(--cb-danger-ink);
    font-family: inherit;
    font-size: 12.5px;
    font-weight: 600;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.share-close-btn:hover {
    background: #f2bcbc;
}

.share-empty {
    padding: 56px 20px;
    text-align: center;
    background: var(--cb-surface);
    border: 1px dashed var(--cb-border-strong);
    border-radius: var(--cb-radius);
    color: var(--cb-muted);
}

.share-empty i {
    font-size: 32px;
    color: var(--cb-primary);
}

.share-empty h3 {
    margin: 12px 0 6px;
    color: var(--cb-heading);
}

.share-empty p {
    margin: 0 0 16px;
}

.share-no-results {
    display: none;
    padding: 36px 20px;
    text-align: center;
    background: var(--cb-surface);
    border: 1px solid var(--cb-border);
    border-radius: var(--cb-radius);
    color: var(--cb-muted);
}

.share-flash {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 16px;
    padding: 12px 16px;
    border: 1px solid var(--cb-primary-soft);
    border-radius: var(--cb-radius-sm);
    background: var(--cb-primary-tint);
    color: var(--cb-primary-dark);
    font-size: 13.5px;
    font-weight: 500;
}

@media (max-width: 767.98px) {
    .share-summary {
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
    }

    .share-summary-item {
        padding: 14px 16px;
    }

    .share-toolbar {
        gap: 8px;
    }

    .share-links {
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
    }

    .share-row {
        padding: 16px;
    }

    .share-row-top {
        gap: 8px;
    }

    .share-row-stats {
        gap: 12px;
    }

    .share-manage-btn {
        padding: 0 12px;
        font-size: 13px;
    }
}
</style>

<?php
$activeShares = 0;
$totalDownloads = 0;
$totalViews = 0;
foreach ($files as $item) {
    $activeShares += (file_direct_share_is_enabled($item) ? 1 : 0) + (file_normal_share_is_enabled($item) ? 1 : 0);
    $totalDownloads += intval($item['count']);
    $totalViews += intval($item['share_count']);
}
?>

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 32%; left: 82%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-share-alt"></i> 分享链接管理</span>
            <h1>我的分享</h1>
            <p>集中管理直链与普通分享链接，查看访问、下载状态并关闭失效链接。</p>
        </div>
    </div>
</section>

<main class="cb-content">
    <?php if ($flash): ?><div class="share-flash"><i class="fa fa-info-circle"></i><span><?php echo htmlspecialchars($flash); ?></span></div><?php endif; ?>

    <section class="share-summary" aria-label="分享概览">
        <div class="share-summary-item">
            <span class="share-summary-icon is-sky"><i class="fa fa-files-o"></i></span>
            <div class="share-summary-copy">
                <span>分享文件</span>
                <strong><?php echo count($files); ?></strong>
            </div>
        </div>
        <div class="share-summary-item">
            <span class="share-summary-icon is-corporate"><i class="fa fa-link"></i></span>
            <div class="share-summary-copy">
                <span>启用链接</span>
                <strong><?php echo $activeShares; ?></strong>
            </div>
        </div>
        <div class="share-summary-item">
            <span class="share-summary-icon is-elegance"><i class="fa fa-bar-chart"></i></span>
            <div class="share-summary-copy">
                <span>累计访问 / 下载</span>
                <strong><?php echo $totalViews; ?> / <?php echo $totalDownloads; ?></strong>
            </div>
        </div>
    </section>

    <div class="share-toolbar">
        <div class="share-search-wrap">
            <i class="fa fa-search"></i>
            <input id="shareSearch" class="share-search" type="search" placeholder="搜索文件名">
        </div>
        <select id="shareFilter" class="share-filter" aria-label="筛选分享状态">
            <option value="all">全部分享</option>
            <option value="active">有启用链接</option>
            <option value="off">链接已关闭</option>
            <option value="expired">已失效</option>
        </select>
    </div>

    <?php if (!$files): ?>
    <section class="share-empty">
        <i class="fa fa-share-alt"></i>
        <h3>还没有分享文件</h3>
        <p>在网盘文件管理中开启直链或普通分享后，会显示在这里。</p>
        <a class="cb-btn cb-btn-alt-primary" href="../disk.php"><i class="fa fa-folder-open cb-icon-muted"></i><span>我的网盘</span></a>
    </section>
    <?php else: ?>
    <section class="share-list" id="shareList">
    <?php foreach ($files as $file): ?>
    <?php
        $directOn = file_direct_share_is_enabled($file);
        $normalOn = file_normal_share_is_enabled($file);
        $expired = file_share_is_expired($file);
        $directUrl = $rootSiteUrl . 'file.php?hash=' . $file['hash'];
        $normalUrl = !empty($file['share_key']) ? $rootSiteUrl . 'share.php?key=' . $file['share_key'] : '';
        $hasActiveLink = $directOn || $normalOn;
        $searchableName = function_exists('mb_strtolower') ? mb_strtolower($file['name'], 'UTF-8') : strtolower($file['name']);
    ?>
    <article class="share-row" data-name="<?php echo htmlspecialchars($searchableName); ?>" data-state="<?php echo $expired ? 'expired' : ($hasActiveLink ? 'active' : 'off'); ?>">
        <div class="share-row-top">
            <?php echo file_tone_icon_html($file['type'], 'ol-row-icon'); ?>
            <div class="share-row-main">
                <span class="share-row-name" title="<?php echo htmlspecialchars($file['name']); ?>"><?php echo htmlspecialchars($file['name']); ?></span>
                <div class="share-row-meta"><?php echo size_format($file['size']); ?> · <?php echo htmlspecialchars($file['addtime']); ?></div>
            </div>
            <a class="cb-btn cb-btn-alt-secondary cb-btn-sm share-manage-btn" href="../file.php?hash=<?php echo rawurlencode($file['hash']); ?>"><i class="fa fa-sliders"></i><span>管理</span></a>
        </div>
        <div class="share-row-stats" aria-label="分享数据">
            <span class="share-chip"><i class="fa fa-download"></i> <?php echo intval($file['count']); ?> 次下载</span>
            <span class="share-chip"><i class="fa fa-eye"></i> <?php echo intval($file['share_count']); ?> 次访问</span>
            <span class="share-chip"><i class="fa fa-clock-o"></i> <?php echo $expired ? '已失效' : (!empty($file['share_expires_at']) ? '有效至 ' . htmlspecialchars($file['share_expires_at']) : '长期有效'); ?></span>
        </div>
        <div class="share-row-details">
            <button type="button" class="share-details-toggle" aria-expanded="false"><span>查看链接详情</span><i class="fa fa-chevron-down" aria-hidden="true"></i></button>
            <div class="share-details-panel" hidden>
        <div class="share-links">
            <div class="share-link <?php echo $directOn ? '' : 'is-off'; ?>">
                <div class="share-link-head"><span>直链</span><span class="share-state <?php echo $directOn ? '' : 'is-off'; ?>"><?php echo $directOn ? '已开启' : ($expired ? '已失效' : '已关闭'); ?></span></div>
                <div class="share-url" title="<?php echo htmlspecialchars($directUrl); ?>"><?php echo htmlspecialchars($directUrl); ?></div>
                <?php if ($directOn): ?><form method="post" onsubmit="return confirm('关闭该文件直链？');"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>"><input type="hidden" name="file_id" value="<?php echo intval($file['id']); ?>"><input type="hidden" name="channel" value="direct"><button class="share-close-btn">关闭直链</button></form><?php endif; ?>
            </div>
            <div class="share-link <?php echo $normalOn ? '' : 'is-off'; ?>">
                <div class="share-link-head"><span>普通链接</span><span class="share-state <?php echo $normalOn ? '' : 'is-off'; ?>"><?php echo $normalOn ? '已开启' : ($expired ? '已失效' : '已关闭'); ?></span></div>
                <div class="share-url" title="<?php echo htmlspecialchars($normalUrl); ?>"><?php echo $normalUrl ? htmlspecialchars($normalUrl) : '尚未生成'; ?></div>
                <?php if ($normalOn): ?><form method="post" onsubmit="return confirm('关闭该普通分享链接？');"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>"><input type="hidden" name="file_id" value="<?php echo intval($file['id']); ?>"><input type="hidden" name="channel" value="normal"><button class="share-close-btn">关闭普通链接</button></form><?php endif; ?>
            </div>
        </div>
            </div>
        </div>
    </article>
    <?php endforeach; ?>
    </section>
    <div id="shareNoResults" class="share-no-results">没有匹配的分享文件。</div>
    <?php endif; ?>
</main>
<script>document.addEventListener('DOMContentLoaded',function(){var search=document.getElementById('shareSearch'),filter=document.getElementById('shareFilter'),rows=Array.from(document.querySelectorAll('.share-row')),empty=document.getElementById('shareNoResults');function update(){var query=(search.value||'').trim().toLocaleLowerCase();var visible=0;rows.forEach(function(row){var matchesName=(row.dataset.name||'').indexOf(query)!==-1;var matchesState=filter.value==='all'||(filter.value==='active'&&row.dataset.state==='active')||(filter.value==='off'&&row.dataset.state==='off')||(filter.value==='expired'&&row.dataset.state==='expired');row.hidden=!(matchesName&&matchesState);if(!row.hidden)visible++;});if(empty)empty.style.display=visible?'none':'block';}search.addEventListener('input',update);filter.addEventListener('change',update);document.querySelectorAll('.share-details-toggle').forEach(function(toggle){toggle.addEventListener('click',function(){var panel=toggle.nextElementSibling,expanded=toggle.getAttribute('aria-expanded')==='true';toggle.setAttribute('aria-expanded',expanded?'false':'true');toggle.querySelector('span').textContent=expanded?'查看链接详情':'收起链接详情';panel.hidden=expanded;});});});</script>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
