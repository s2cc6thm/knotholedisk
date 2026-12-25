<?php

declare(strict_types=1);

return static function (array $data): void {
    $notice = (string) ($data['notice'] ?? '');
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-info cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-elegance cb-bubble-pos-2"></span>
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
            <h2 class="cb-block-title"><i class="fa fa-info-circle"></i><span>服务与存储说明</span></h2>
        </div>
        <div class="tour-notice-body">
            <?php if ($notice !== ''): ?>
            <?= htmlspecialchars_decode($notice, ENT_QUOTES) ?>
            <?php else: ?>
            <p>游客上传的文件仅与当前浏览器的本地凭证关联。请勿清理浏览器 Cookie 或站点存储数据，否则无法在游客列表中再次找回记录。</p>
            <p>如需跨设备长期管理、建立多级文件夹、设置分享密码或使用回收站恢复功能，建议注册并登录个人账号；登录后当前浏览器的游客文件将自动认领至你的账户下。</p>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php
};
