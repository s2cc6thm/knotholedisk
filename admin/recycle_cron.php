<?php
include '../includes/common.php';
if($islogin!=1){header('Location: login.php');exit;}
$csrf = $_SESSION['recycle_cron_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['recycle_cron_csrf'] = $csrf;
$flash = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='rotate') {
    if (!hash_equals($csrf, (string)($_POST['csrf']??''))) $flash='请求已过期，请刷新后重试。';
    else { saveSetting('recycle_cron_token', bin2hex(random_bytes(32))); $conf=getAllSetting(); $flash='Cron Token 已更新，旧链接立即失效。'; }
}
$token=(string)($conf['recycle_cron_token']??'');
$cronUrl=rtrim($siteurl,'/').'/cron_recycle_purge.php?token='.rawurlencode($token);
$pending=intval($DB->getColumn("SELECT COUNT(*) FROM pre_file WHERE lifecycle_status='deleted' AND purge_after IS NOT NULL AND purge_after<=NOW()"));
$title='回收站清理任务';include './head.php';
?>
<div class="main-content">
    <div class="page-header">
        <h1 class="page-title"><i class="fa fa-clock-o"></i> 回收站清理任务</h1>
        <p class="page-desc">定时清理超过 30 天的登录用户回收站文件。每次最多处理 200 个，重复执行安全。</p>
    </div>
    <?php if($flash): ?><div class="alert alert-info"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>

    <section class="admin-panel">
        <div class="panel-row">
            <div class="panel-row-icon"><i class="fa fa-trash-o"></i></div>
            <div class="panel-row-body">
                <h3>当前待清理</h3>
                <p>已到期但尚未删除的回收站文件，执行下面的 Cron 地址后才会真正移除。</p>
            </div>
            <span class="stat-pill"><?php echo $pending; ?> 个文件</span>
        </div>
    </section>

    <section class="admin-panel">
        <h3>Cron 地址</h3>
        <div class="copy-row">
            <input type="text" class="form-control" id="cronUrl" value="<?php echo htmlspecialchars($cronUrl); ?>" readonly onclick="this.select()">
            <button type="button" class="btn btn-secondary" id="copyCron"><i class="fa fa-clipboard"></i> 复制</button>
        </div>
        <p class="help-block">宝塔计划任务：新建「访问 URL」类型任务，粘贴上面的地址，建议每小时执行一次。请勿向他人泄露该链接。</p>
    </section>

    <section class="admin-panel">
        <h3>Token 安全</h3>
        <p class="help-block" style="margin:0 0 14px">轮换后旧链接立即失效，需要到宝塔计划任务里替换成新地址。</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
            <button class="btn btn-warning" name="action" value="rotate" onclick="return confirm('更新后旧 Cron 链接会立即失效，确定继续？')"><i class="fa fa-refresh"></i> 轮换 Cron Token</button>
        </form>
    </section>
</div>
<script>
(function () {
    var input = document.getElementById('cronUrl');
    var btn = document.getElementById('copyCron');
    if (!input || !btn) return;
    btn.addEventListener('click', function () {
        var text = input.value;
        var done = function () {
            btn.innerHTML = '<i class="fa fa-check"></i> 已复制';
            setTimeout(function () { btn.innerHTML = '<i class="fa fa-clipboard"></i> 复制'; }, 1600);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, fallback);
        } else {
            fallback();
        }
        function fallback() {
            input.removeAttribute('readonly');
            input.select();
            try { document.execCommand('copy'); done(); } catch (e) { input.setAttribute('readonly', 'readonly'); }
            input.setAttribute('readonly', 'readonly');
        }
    });
})();
</script>
</body></html>
