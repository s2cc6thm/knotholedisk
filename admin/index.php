<?php
define('IN_ADMIN', true);
include("../includes/common.php");
$title='树洞网盘管理中心';
$pageCss = 'admin-dashboard.css?v=5';
include './head.php';
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");
?>
<?php
$mysqlversion=$DB->getColumn("select VERSION()");
$hour = intval(date('G'));
if ($hour < 5) {
    $greeting = '凌晨好';
} elseif ($hour < 9) {
    $greeting = '早上好';
} elseif ($hour < 12) {
    $greeting = '上午好';
} elseif ($hour < 14) {
    $greeting = '中午好';
} elseif ($hour < 18) {
    $greeting = '下午好';
} else {
    $greeting = '晚上好';
}
?>
<div id="popup-notice-modal"></div>
<div class="main-content od-dash">
<div id="browser-notice"></div>

<div class="page-header-section">
    <div class="page-title">
        <div class="page-title-icon"><i class="fa fa-home"></i></div>
        <div class="page-title-text">
            <h1>后台首页</h1>
            <p class="od-subline">
                <span class="od-greeting"><?php echo $greeting; ?>，<b><?php echo htmlspecialchars($conf['admin_user']); ?></b></span>
                <span class="od-sep"></span>
                <span class="od-chip"><i class="fa fa-tag"></i>v<?php echo htmlspecialchars(APP_VERSION); ?></span>
                <span class="od-chip"><i class="fa fa-calendar-o"></i><?php echo date('Y-m-d'); ?></span>
                <span class="od-chip"><i class="fa fa-clock-o"></i><?php echo date('H:i'); ?></span>
            </p>
        </div>
    </div>
    <div class="od-badges">
        <span class="od-badge od-badge--brand"><i class="fa fa-code"></i> PHP <?php echo htmlspecialchars(phpversion()); ?></span>
        <span class="od-badge od-badge--neutral"><i class="fa fa-database"></i> MySQL <?php echo htmlspecialchars($mysqlversion); ?></span>
        <span class="od-badge od-badge--neutral"><i class="fa fa-server"></i> <?php echo htmlspecialchars((string) $_SERVER['SERVER_SOFTWARE']); ?></span>
        <?php if (is_https()) { ?>
        <span class="od-badge od-badge--green"><i class="fa fa-lock"></i> HTTPS 已启用</span>
        <?php } else { ?>
        <span class="od-badge od-badge--amber"><i class="fa fa-unlock-alt"></i> 未启用 HTTPS</span>
        <?php } ?>
    </div>
</div>

<div class="od-stats">
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-blue"><i class="fa fa-cloud"></i></span>
            <span class="od-badge od-badge--blue">文件总数</span>
        </div>
        <div class="od-stat-num" id="count1">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-green"><i class="fa fa-cloud-upload"></i></span>
            <span class="od-badge od-badge--green">今日上传</span>
        </div>
        <div class="od-stat-num" id="count2">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-amber"><i class="fa fa-inbox"></i></span>
            <span class="od-badge od-badge--amber">昨日上传</span>
        </div>
        <div class="od-stat-num" id="count3">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./user.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-violet"><i class="fa fa-users"></i></span>
            <span class="od-badge od-badge--violet">用户总数</span>
        </div>
        <div class="od-stat-num" id="count4">0</div>
        <span class="od-stat-more">查看用户<i class="fa fa-angle-right"></i></span>
    </a>
</div>

<div class="od-grid">
    <section class="od-card">
        <header class="od-card-head">
            <span class="od-card-icon is-amber"><i class="fa fa-bullhorn"></i></span>
            <h2>系统公告</h2>
            <button type="button" class="od-card-refresh" id="refreshNoticeBtn" title="刷新公告" aria-label="刷新公告">
                <i class="fa fa-refresh"></i>
            </button>
        </header>
        <div class="od-card-body" id="checkupdate">
            <div class="notice-load">
                <div class="notice-load-icon"><i class="fa fa-spinner"></i></div>
                <span class="notice-load-text">正在加载公告…</span>
            </div>
        </div>
    </section>
    <section class="od-card">
        <header class="od-card-head">
            <span class="od-card-icon is-brand"><i class="fa fa-server"></i></span>
            <h2>服务器信息</h2>
        </header>
        <ul class="od-list">
            <li class="od-list-item">
                <span class="od-list-label">程序版本</span>
                <span class="od-list-values">
                    <span class="od-pill">v<?php echo htmlspecialchars(APP_VERSION); ?></span>
                    <span class="od-pill od-pill--muted">#<?php echo htmlspecialchars((string) VERSION_CODE); ?></span>
                </span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">PHP 版本</span>
                <span class="od-list-values">
                    <span class="od-pill"><?php echo htmlspecialchars(phpversion()); ?></span>
                    <span class="od-pill od-pill--muted"><?php echo ini_get('safe_mode') ? '线程安全' : '非线程安全'; ?></span>
                </span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">MySQL 版本</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars($mysqlversion); ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">WEB 软件</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars((string) $_SERVER['SERVER_SOFTWARE']); ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">服务器时间</span>
                <span class="od-list-values"><span class="od-pill"><?php echo $date; ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">POST 数据上限</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars(ini_get('post_max_size')); ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">单文件上传上限</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars(ini_get('upload_max_filesize')); ?></span></span>
            </li>
        </ul>
    </section>
</div>
</div>
<script src="<?php echo asset_url('js/admin-index.js', '../assets/'); ?>"></script>

