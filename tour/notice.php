<?php
include('../includes/common.php');
$title = '游客公告 - ' . $conf['title'];
include SYSTEM_ROOT . 'header.php';
?>
<style>
.tour-subbar {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
}

.tour-tabs {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 8px;
}

.tour-notice-body {
    padding: 24px;
    font-size: 14px;
    line-height: 1.8;
    color: var(--cb-text);
    overflow-wrap: break-word;
    max-width: 72ch;
}

.tour-notice-body p {
    margin: 0 0 12px;
}

.tour-notice-body p:last-child {
    margin-bottom: 0;
}
</style>

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-info" style="top: 20%; left: 12%;"></span>
    <span class="cb-bubble cb-bg-elegance" style="top: 40%; left: 82%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-bullhorn"></i> 游客须知</span>
            <h1>游客中心说明</h1>
            <p>关于临时文件保存周期、设备关联方式与升级个人网盘的说明。</p>
        </div>
    </div>
</section>

<div class="cb-content">
    <div class="tour-subbar">
        <nav class="tour-tabs" aria-label="游客中心切换">
            <a class="cb-btn cb-btn-alt-secondary" href="index.php"><i class="fa fa-folder-open-o cb-icon-muted"></i><span>我的文件</span></a>
            <a class="cb-btn cb-btn-alt-primary" href="notice.php"><i class="fa fa-bullhorn cb-icon-muted"></i><span>使用说明</span></a>
        </nav>
    </div>

    <section class="cb-block">
        <div class="cb-block-head">
            <h2 class="cb-block-title"><i class="fa fa-info-circle" style="color:var(--cb-primary)"></i><span>服务与存储说明</span></h2>
        </div>
        <div class="tour-notice-body">
            <?php if(!empty($conf['tour_notice'])){ echo htmlspecialchars_decode($conf['tour_notice'], ENT_QUOTES); }else{ ?>
            <p>游客上传的文件仅与当前浏览器的本地凭证关联。请勿清理浏览器 Cookie 或站点存储数据，否则无法在游客列表中再次找回记录。</p>
            <p>如需跨设备长期管理、建立多级文件夹、设置分享密码或使用回收站恢复功能，建议注册并登录个人账号；登录后当前浏览器的游客文件将自动认领至你的账户下。</p>
            <?php } ?>
        </div>
    </section>
</div>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
</body>
</html>
