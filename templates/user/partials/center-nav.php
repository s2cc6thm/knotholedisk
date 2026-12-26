<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $active = (string) ($data['active'] ?? 'dashboard');
    $items = [
        'dashboard' => ['user_center.php', '个人中心', 'fa-user-circle'],
        'quota' => ['user_center.php?view=quota', '资源配额', 'fa-database'],
        'profile' => ['user_center.php?view=profile', '个人资料', 'fa-user'],
        'redeem' => ['user_center.php?view=redeem', '卡密兑换', 'fa-ticket'],
        'security' => ['user_center.php?view=security', '账号安全', 'fa-shield'],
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
