<?php
$centerNavItems = [
    'dashboard' => ['user_center.php', '个人中心', 'fa-user-circle'],
    'quota' => ['quota.php', '资源配额', 'fa-database'],
    'profile' => ['profile.php', '个人资料', 'fa-user'],
    'redeem' => ['redeem.php', '卡密兑换', 'fa-ticket'],
    'security' => ['security.php', '账号安全', 'fa-shield'],
    'wallet' => ['wallet.php', '我的钱包', 'fa-credit-card'],
    'webdav' => ['webdav.php', 'WebDAV 同步', 'fa-folder-open'],
];
$centerNavActive = isset($centerNavActive) ? $centerNavActive : 'dashboard';
?>
<nav class="center-subnav" aria-label="个人中心导航">
    <?php foreach ($centerNavItems as $navKey => $navItem): ?>
    <a class="center-subnav-item<?php echo $navKey === $centerNavActive ? ' is-active' : ''; ?>" href="<?php echo $navItem[0]; ?>"<?php echo $navKey === $centerNavActive ? ' aria-current="page"' : ''; ?>>
        <i class="fa <?php echo $navItem[2]; ?>" aria-hidden="true"></i><span><?php echo $navItem[1]; ?></span>
    </a>
    <?php endforeach; ?>
</nav>
