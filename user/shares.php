<?php
chdir(dirname(__DIR__));
include 'includes/common.php';
if (!$islogin2) { header('Location: login.php'); exit; }

file_share_install_schema();
$files = $DB->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND (NULLIF(share_key,'') IS NOT NULL OR COALESCE(direct_share_enabled,0)=1 OR COALESCE(normal_share_enabled,0)=1) ORDER BY id DESC", [':uid'=>$uid]);
$title = '我的分享 - ' . $conf['title'];
include SYSTEM_ROOT . 'header.php';
?>
<link rel="stylesheet" href="../assets/css/shares.css?v=1">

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
            <p>集中查看已分享文件的访问、下载与有效期状态，点击管理可进入详情页配置链接。</p>
        </div>
    </div>
</section>

<main class="cb-content">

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
        $hasActiveLink = $directOn || $normalOn;
        $rowState = $expired ? 'expired' : ($hasActiveLink ? 'active' : 'off');
        $stateLabel = $expired ? '已失效' : ($hasActiveLink ? '分享中' : '已关闭');
        $expiryText = $expired ? '已失效' : (!empty($file['share_expires_at']) ? '有效至 ' . htmlspecialchars($file['share_expires_at']) : '长期有效');
        $searchableName = function_exists('mb_strtolower') ? mb_strtolower($file['name'], 'UTF-8') : strtolower($file['name']);
    ?>
    <article class="share-row<?php echo $rowState !== 'active' ? ' is-muted-card' : ''; ?>" data-name="<?php echo htmlspecialchars($searchableName); ?>" data-state="<?php echo $rowState; ?>">
        <div class="share-row-head">
            <?php echo file_tone_icon_html($file['type'], 'ol-row-icon'); ?>
            <div class="share-row-main">
                <div class="share-row-title-line">
                    <span class="share-row-name" title="<?php echo htmlspecialchars($file['name']); ?>"><?php echo htmlspecialchars($file['name']); ?></span>
                    <span class="share-status-pill is-<?php echo $rowState; ?>"><?php echo $stateLabel; ?></span>
                </div>
                <div class="share-row-meta">
                    <span><?php echo size_format($file['size']); ?></span>
                    <span class="share-meta-dot" aria-hidden="true"></span>
                    <span><?php echo htmlspecialchars($file['addtime']); ?></span>
                </div>
            </div>
            <div class="share-row-metrics" aria-label="分享数据">
                <div class="share-metric">
                    <strong><?php echo intval($file['count']); ?></strong>
                    <span><i class="fa fa-download" aria-hidden="true"></i>下载</span>
                </div>
                <div class="share-metric">
                    <strong><?php echo intval($file['share_count']); ?></strong>
                    <span><i class="fa fa-eye" aria-hidden="true"></i>访问</span>
                </div>
            </div>
            <div class="share-row-actions">
                <a class="cb-btn share-manage-btn" href="../file.php?hash=<?php echo rawurlencode($file['hash']); ?>"><i class="fa fa-sliders" aria-hidden="true"></i><span>管理</span></a>
            </div>
        </div>
        <div class="share-row-foot">
            <span class="share-expiry<?php echo $expired ? ' is-expired' : ''; ?>"><i class="fa fa-clock-o" aria-hidden="true"></i><span><?php echo $expiryText; ?></span></span>
            <div class="share-channel-tags">
                <?php if ($directOn): ?><span class="share-channel-tag"><i class="fa fa-bolt" aria-hidden="true"></i>直链</span><?php endif; ?>
                <?php if ($normalOn): ?><span class="share-channel-tag"><i class="fa fa-link" aria-hidden="true"></i>普通链接</span><?php endif; ?>
                <?php if (!$directOn && !$normalOn): ?><span class="share-channel-tag is-empty">暂无开启通道</span><?php endif; ?>
            </div>
        </div>
    </article>
    <?php endforeach; ?>
    </section>
    <div id="shareNoResults" class="share-no-results">没有匹配的分享文件。</div>
    <?php endif; ?>
</main>
<script>document.addEventListener('DOMContentLoaded',function(){var search=document.getElementById('shareSearch'),filter=document.getElementById('shareFilter'),list=document.getElementById('shareList'),rows=Array.from(document.querySelectorAll('.share-row')),empty=document.getElementById('shareNoResults');function update(){var query=(search.value||'').trim().toLocaleLowerCase();var visible=0;rows.forEach(function(row){var matchesName=(row.dataset.name||'').indexOf(query)!==-1;var matchesState=filter.value==='all'||(filter.value==='active'&&row.dataset.state==='active')||(filter.value==='off'&&row.dataset.state==='off')||(filter.value==='expired'&&row.dataset.state==='expired');row.hidden=!(matchesName&&matchesState);if(!row.hidden)visible++;});if(list)list.hidden=!visible;if(empty)empty.style.display=visible?'none':'block';}if(search)search.addEventListener('input',update);if(filter)filter.addEventListener('change',update);});</script>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
