<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $active = (string) ($data['active'] ?? 'dashboard');
    $items = [
        'dashboard' => ['user_center.php', '个人中心', 'fa-user-circle'],
        'quota' => ['quota.php', '资源配额', 'fa-database'],
        'profile' => ['profile.php', '个人资料', 'fa-user'],
        'redeem' => ['redeem.php', '卡密兑换', 'fa-ticket'],
        'security' => ['security.php', '账号安全', 'fa-shield'],
        'wallet' => ['wallet.php', '我的钱包', 'fa-credit-card'],
        'webdav' => ['webdav.php', 'WebDAV 同步', 'fa-folder-open'],
    ];
?>
<nav class="center-subnav" aria-label="个人中心导航">
    <?php foreach ($items as $key => $item): ?>
    <?php $isActive = $key === $active; ?>
    <a class="center-subnav-item<?= $isActive ? ' is-active' : '' ?>" href="<?= View::e($item[0]) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
        <i class="fa <?= View::e($item[2]) ?>" aria-hidden="true"></i><span><?= View::e($item[1]) ?></span>
    </a>
    <?php endforeach; ?>
</nav>
<?php
};
