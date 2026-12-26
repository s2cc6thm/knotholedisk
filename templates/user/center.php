<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $view = (string) ($data['view'] ?? 'dashboard');
    $isDashboard = !empty($data['isDashboard']);
    $viewTitle = (string) ($data['viewTitle'] ?? '');
    $viewDescription = (string) ($data['viewDescription'] ?? '');
    $csrf = (string) ($data['csrf'] ?? '');
    $resourceInfo = is_array($data['resourceInfo'] ?? null) ? $data['resourceInfo'] : null;
    $announcements = is_array($data['announcements'] ?? null) ? $data['announcements'] : [];
    $emailEnabled = !empty($data['emailEnabled']);
    $user = is_array($data['user'] ?? null) ? $data['user'] : [];
    $displayName = (string) ($data['displayName'] ?? '');
    $isVip = !empty($data['isVip']);
    $qqBound = !empty($data['qqBound']);
    $wxBound = !empty($data['wxBound']);
    $emailBound = !empty($data['emailBound']);
    $avatarUrl = (string) ($data['avatarUrl'] ?? '');
    $defaultAvatarSvg = (string) ($data['defaultAvatarSvg'] ?? '');
    $username = (string) ($user['username'] ?? '');
    $email = (string) ($user['email'] ?? '');
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $redeemHistory = is_array($data['redeemHistory'] ?? null) ? $data['redeemHistory'] : [];
?>
<?php if ($isDashboard): ?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-5"></span>
    <div class="cb-page-hero-inner">
        <div class="center-hero-identity">
            <img class="center-hub-avatar" src="<?= View::e($avatarUrl) ?>" alt="<?= View::e($displayName) ?> 的头像" data-avatar-fallback="<?= View::e($defaultAvatarSvg) ?>">
            <div class="cb-page-hero-title">
                <span class="cb-eyebrow"><i class="fa fa-user-circle"></i> 账户管理</span>
                <h1>你好，<?= View::e($displayName) ?><?php if ($isVip): ?> <span class="center-hub-level">VIP</span><?php endif; ?></h1>
                <p>@<?= View::e($username) ?> · 在这里管理你的账号、配额与安全设置。</p>
            </div>
        </div>
    </div>
</section>
<?php else: ?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-sliders"></i> 账户管理</span>
            <h1><?= View::e($viewTitle) ?></h1>
            <p><?= View::e($viewDescription) ?></p>
        </div>
        <div class="cb-page-hero-actions">
            <a class="cb-btn cb-btn-alt-secondary" href="user_center.php"><i class="fa fa-angle-left cb-icon-muted"></i><span>返回个人中心</span></a>
        </div>
    </div>
</section>
<?php endif; ?>

<div class="cb-content user-center-page center-view-<?= View::e($view) ?>">
    <?php if (!$isDashboard): ?>
    <?php View::render('user/partials/center-nav', ['active' => $view]); ?>
    <?php endif; ?>
    <?php if ($isDashboard): ?>
    <?php View::render('user/partials/center-dashboard', [
        'resourceInfo' => $resourceInfo,
        'announcements' => $announcements,
        'emailBound' => $emailBound,
        'isVip' => $isVip,
    ]); ?>
    <?php endif; ?>
    <div class="center-detail-shell">
        <?php View::render('user/partials/center-quota-card', ['resourceInfo' => $resourceInfo]); ?>
        <?php View::render('user/partials/center-redeem-card', ['csrf' => $csrf, 'redeemHistory' => $redeemHistory]); ?>
        <?php View::render('user/partials/center-profile-card', [
            'csrf' => $csrf,
            'user' => $user,
            'emailEnabled' => $emailEnabled,
        ]); ?>
        <?php View::render('user/partials/center-security-card', [
            'csrf' => $csrf,
            'emailEnabled' => $emailEnabled,
            'email' => $email,
            'qqBound' => $qqBound,
            'wxBound' => $wxBound,
            'emailBound' => $emailBound,
            'conf' => $conf,
        ]); ?>
    </div>
</div>
<?php
};
