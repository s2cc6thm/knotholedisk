<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;
use RainbowDrive\Support\Asset;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

return static function (array $data): void {
    if (!Auth::isAdmin()) {
        if (!headers_sent()) {
            header('Location: login.php');
        }
        exit;
    }
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $title = (string) ($data['title'] ?? '');
    $pageCss = is_array($data['pageCss'] ?? null) ? $data['pageCss'] : [];
    $cdnCss = is_array($data['cdnCss'] ?? null) ? $data['cdnCss'] : [];
    $siteIcon = (string) ($conf['site_icon'] ?? '');
    $siteTitle = (string) ($conf['title'] ?? '');
    $currentPage = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '.php');
    $currentMode = isset($_GET['mode']) && is_string($_GET['mode']) ? $_GET['mode'] : '';
    if ($currentPage === 'set' && $currentMode === '') {
        $currentMode = 'site';
    }
    $navActive = static function (string $page, ?string $mode = null) use ($currentPage, $currentMode): string {
        if ($currentPage !== $page) {
            return '';
        }
        if ($mode === null) {
            return $currentMode === '' ? 'active' : '';
        }
        return $currentMode === $mode ? 'active' : '';
    };
    $settingsActive = $currentPage === 'set' || in_array($currentPage, ['set_stor', 'set_email', 'payment', 'recycle_cron', 'operations', 'update'], true) ? 'active' : '';
    $mainActive = static fn (string $pages): string => (string) (Http::checkIfActive($pages) ?? '');
?>
<!DOCTYPE html>
<html lang="zh-cn">
<head>
  <meta charset="utf-8"/>
  <meta name="renderer" content="webkit">
  <meta name="viewport" content="width=device-width,height=device-height,initial-scale=1.0,maximum-scale=1.0,user-scalable=no">
  <meta name="csrf-token" content="<?= View::e(Security::csrfToken()) ?>"/>
  <title><?= View::e($title) ?></title>
  <link href="<?= View::e(Asset::cdn('bootstrap_css')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::cdn('font_awesome_css')) ?>" rel="stylesheet"/>
  <?php foreach ($cdnCss as $cdnKey): ?>
  <link href="<?= View::e(Asset::cdn((string) $cdnKey)) ?>" rel="stylesheet"/>
  <?php endforeach; ?>
  <link href="<?= View::e(Asset::url('css/bootstrap-table.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/base.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/layout-components.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/tables-modals.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/responsive-grid.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/dashboard-cards.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/dashboard-charts.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/dashboard-tables.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/admin/dashboard-responsive.css', '../assets/')) ?>" rel="stylesheet"/>
  <link href="<?= View::e(Asset::url('css/layer-theme.css', '../assets/')) ?>" rel="stylesheet"/>
  <?php foreach ($pageCss as $cssFile): ?>
  <link href="<?= View::e(Asset::url('css/' . (string) $cssFile, '../assets/')) ?>" rel="stylesheet"/>
  <?php endforeach; ?>
  <link href="<?= View::e(Asset::url('css/admin-select.css', '../assets/')) ?>" rel="stylesheet"/>
  <script src="<?= View::e(Asset::cdn('jquery_js')) ?>"></script>
  <script src="<?= View::e(Asset::url('js/csrf-setup.js', '../assets/')) ?>"></script>
  <script src="<?= View::e(Asset::cdn('bootstrap_js')) ?>"></script>
  <script src="<?= View::e(Asset::cdn('layer_js')) ?>"></script>
</head>
<body class="admin-logged-in">
  <nav class="navbar navbar-fixed-top admin-topbar">
    <div class="topbar-container">
      <div class="topbar-left">
        <button type="button" class="sidebar-toggle" id="sidebarToggle" title="切换侧边栏">
          <i class="fa fa-bars"></i>
        </button>
        <a class="topbar-brand" href="./"><?php if ($siteIcon !== ''): ?><i class="fa <?= View::e($siteIcon) ?>"></i><?php endif; ?> <?= View::e($siteTitle) ?></a>
      </div>
      <div class="topbar-right">
        <a href="./login.php?logout=1" class="logout-btn" data-confirm="是否确定退出登录？" title="退出登录">
          <i class="fa fa-sign-out"></i>
          <span class="logout-text">退出</span>
        </a>
      </div>
    </div>
  </nav>
  <aside class="admin-sidebar" id="adminSidebar">
    <nav class="sidebar-nav">
      <ul class="sidebar-menu">
        <li class="sidebar-item <?= View::e($mainActive('index')) ?>">
          <a href="./" class="sidebar-link">
            <i class="fa fa-home"></i>
            <span class="sidebar-text">后台首页</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('file')) ?>">
          <a href="./file.php" class="sidebar-link">
            <i class="fa fa-folder-open"></i>
            <span class="sidebar-text">文件管理</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('user')) ?>">
          <a href="./user.php" class="sidebar-link">
            <i class="fa fa-users"></i>
            <span class="sidebar-text">用户管理</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('card')) ?>">
          <a href="./card.php" class="sidebar-link">
            <i class="fa fa-gift"></i>
            <span class="sidebar-text">卡密管理</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('traffic')) ?>">
          <a href="./traffic.php" class="sidebar-link">
            <i class="fa fa-bar-chart"></i>
            <span class="sidebar-text">流量监控</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('shop')) ?>">
          <a href="./shop.php" class="sidebar-link">
            <i class="fa fa-shopping-bag"></i>
            <span class="sidebar-text">套餐管理</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('orders')) ?>">
          <a href="./orders.php" class="sidebar-link">
            <i class="fa fa-list-alt"></i>
            <span class="sidebar-text">订单管理</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('messages')) ?>">
          <a href="./messages.php" class="sidebar-link">
            <i class="fa fa-envelope"></i>
            <span class="sidebar-text">用户消息</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('file_orders')) ?>">
          <a href="./file_orders.php" class="sidebar-link">
            <i class="fa fa-lock"></i>
            <span class="sidebar-text">付费文件订单</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('withdrawals')) ?>">
          <a href="./withdrawals.php" class="sidebar-link">
            <i class="fa fa-credit-card"></i>
            <span class="sidebar-text">提现审核</span>
          </a>
        </li>
        <li class="sidebar-item <?= View::e($mainActive('ipban')) ?>">
          <a href="./ipban.php" class="sidebar-link">
            <i class="fa fa-ban"></i>
            <span class="sidebar-text">IP封禁管理</span>
          </a>
        </li>
        <li class="sidebar-item has-submenu <?= View::e($settingsActive) ?>">
          <a href="javascript:void(0);" class="sidebar-link">
            <i class="fa fa-cog"></i>
            <span class="sidebar-text">系统设置</span>
            <i class="fa fa-angle-right submenu-arrow"></i>
          </a>
          <ul class="submenu">
            <li class="<?= View::e($navActive('set', 'site')) ?>"><a href="./set.php?mode=site"><i class="fa fa-globe"></i> 网站信息设置</a></li>
            <li class="<?= View::e($navActive('set', 'user')) ?>"><a href="./set.php?mode=user"><i class="fa fa-user"></i> 用户登录设置</a></li>
            <li class="<?= View::e($navActive('set', 'security')) ?>"><a href="./set.php?mode=security"><i class="fa fa-shield"></i> 安全验证设置</a></li>
            <li class="<?= View::e($navActive('set', 'traffic')) ?>"><a href="./set.php?mode=traffic"><i class="fa fa-tachometer"></i> 配额与流量设置</a></li>
            <li class="<?= View::e($navActive('set', 'storage')) ?>"><a href="./set.php?mode=storage"><i class="fa fa-database"></i> 存储类型设置</a></li>
            <li class="<?= View::e($navActive('set', 'email')) ?>"><a href="./set.php?mode=email"><i class="fa fa-envelope"></i> 邮箱配置</a></li>
            <li class="<?= View::e($navActive('set', 'payment')) ?>"><a href="./set.php?mode=payment"><i class="fa fa-credit-card"></i> 支付配置</a></li>
            <li class="<?= View::e($navActive('set', 'file')) ?>"><a href="./set.php?mode=file"><i class="fa fa-upload"></i> 文件上传设置</a></li>
            <li class="<?= View::e($navActive('set', 'green')) ?>"><a href="./set.php?mode=green"><i class="fa fa-shield"></i> 图片检测设置</a></li>
            <li class="<?= View::e($navActive('set', 'api')) ?>"><a href="./set.php?mode=api"><i class="fa fa-code"></i> 系统 API 设置</a></li>
            <li class="<?= View::e($navActive('set', 'iptype')) ?>"><a href="./set.php?mode=iptype"><i class="fa fa-map-marker"></i> IP地址设置</a></li>
            <li class="<?= View::e($navActive('set', 'announcement')) ?>"><a href="./set.php?mode=announcement"><i class="fa fa-bullhorn"></i> 用户中心公告</a></li>
            <li class="<?= View::e($navActive('set', 'tour')) ?>"><a href="./set.php?mode=tour"><i class="fa fa-user-secret"></i> 游客中心公告</a></li>
            <li class="<?= View::e($navActive('set', 'account')) ?>"><a href="./set.php?mode=account"><i class="fa fa-lock"></i> 管理账号设置</a></li>
            <li class="<?= View::e($navActive('set', 'recycle_cron')) ?>"><a href="./set.php?mode=recycle_cron"><i class="fa fa-clock-o"></i> 回收站清理任务</a></li>
            <li class="<?= View::e($navActive('set', 'operations')) ?>"><a href="./set.php?mode=operations"><i class="fa fa-heartbeat"></i> 运营核对</a></li>
            <li class="divider"></li>
            <li class="<?= View::e($navActive('set', 'update')) ?>"><a href="./set.php?mode=update"><i class="fa fa-refresh"></i> 检查系统更新</a></li>
          </ul>
        </li>
      </ul>
    </nav>
    <div class="sidebar-footer">
      <span>树洞网盘</span>
    </div>
  </aside>
  <div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php
};
