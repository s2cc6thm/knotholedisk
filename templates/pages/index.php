<?php

declare(strict_types=1);

use KnotholeDisk\Core\Auth;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $hostedFiles = (int) ($data['hostedFiles'] ?? 0);
    $downloadCount = (int) ($data['downloadCount'] ?? 0);
    $registeredUsers = (int) ($data['registeredUsers'] ?? 0);
    $announcement = (string) ($data['announcement'] ?? '');
    $siteTitle = (string) ($conf['title'] ?? '树洞网盘');
    $description = trim((string) ($conf['description'] ?? ''));
    $startUrl = !empty($conf['userlogin']) ? 'user/login.php' : 'tour/index.php';
?>
<section class="cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-warning cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-success cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-sm cb-bg-corporate cb-bubble-pos-3"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-earth cb-bubble-pos-4"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-pulse cb-bubble-pos-5"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-danger cb-bubble-pos-6"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-warning cb-bubble-pos-7"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-8"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-flat cb-bubble-pos-9"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-earth cb-bubble-pos-10"></span>
    <span class="cb-bubble cb-bg-elegance cb-bubble-pos-11"></span>

    <div class="cb-home-hero-inner">
        <div class="cb-home-lead">
            <span class="cb-home-badge"><i class="fa fa-cloud"></i> 云端文件存储与分发平台</span>
            <h1><?= View::e($siteTitle) ?></h1>
            <p><?= View::e($description !== '' ? $description : '高速上传、安全托管与一键分享，为个人与团队提供简洁可靠的云端文件空间。') ?></p>
            <?php if (!Auth::isUser()): ?>
            <div class="cb-home-cta">
                <a class="cb-btn cb-btn-alt-primary cb-btn-lg" href="<?= View::e($startUrl) ?>">
                    <i class="fa fa-arrow-right cb-icon-muted"></i>
                    <span>立即开始</span>
                </a>
            </div>
            <?php endif; ?>
        </div>

        <div class="cb-home-stats" aria-label="站点统计">
            <p class="cb-home-stats-text">
                <span class="cb-home-stat-line">本站已为 <span class="cb-home-stat"><strong class="cb-home-stat-number" data-count-to="<?= $registeredUsers ?>"><?= number_format($registeredUsers) ?></strong> 位用户</span>提供文件托管服务</span>
                <span class="cb-home-stat-line">共承载 <span class="cb-home-stat"><strong class="cb-home-stat-number" data-count-to="<?= $hostedFiles ?>"><?= number_format($hostedFiles) ?></strong> 个文件</span>，累计下载 <span class="cb-home-stat"><strong class="cb-home-stat-number" data-count-to="<?= $downloadCount ?>"><?= number_format($downloadCount) ?></strong> 次</span></span>
            </p>
        </div>
    </div>
</section>

<section class="cb-skew-wrap" aria-label="核心特性">
    <div class="cb-skew-bg"></div>
    <div class="cb-features-head">
        <span class="cb-features-eyebrow">核心特性</span>
        <h2>从上传到分享，一站式完成</h2>
        <p>围绕文件的上传、分享与多端存取，提供更省心的云端使用体验。</p>
    </div>
    <div class="cb-features-inner">
        <div class="cb-feature-item">
            <div class="cb-feature-box">
                <div class="cb-feature-box-inner is-corporate">
                    <i class="fa fa-cloud-upload"></i>
                </div>
            </div>
            <h3>更高效的云端托管</h3>
            <p>分片直传与哈希秒传校验，游客免登即传，登录账户享专属目录管理。</p>
        </div>
        <div class="cb-feature-item">
            <div class="cb-feature-box">
                <div class="cb-feature-box-inner is-pulse">
                    <i class="fa fa-share-alt"></i>
                </div>
            </div>
            <h3>更灵活的权限分享</h3>
            <p>支持外链直读、音视频图片在线预览、提取密码与有效期精细控制。</p>
        </div>
        <div class="cb-feature-item">
            <div class="cb-feature-box">
                <div class="cb-feature-box-inner is-elegance">
                    <i class="fa fa-rocket"></i>
                </div>
            </div>
            <h3>更便捷的多端同步</h3>
            <p>内置文件广场、回收站保护与标准 WebDAV 协议，跨设备随时存取。</p>
        </div>
    </div>
</section>

<?php if ($announcement !== ''): ?>
<script type="application/json" id="announcement-config"><?= json_encode([
    'title' => '系统公告',
    'content' => htmlspecialchars_decode($announcement, ENT_QUOTES),
    'expireHours' => 1,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
<?php
};
