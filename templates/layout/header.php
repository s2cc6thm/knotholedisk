<?php

declare(strict_types=1);

use KnotholeDisk\Core\Auth;
use KnotholeDisk\Support\Asset;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $nav = is_array($data['nav'] ?? null) ? $data['nav'] : [];
    $title = (string) ($data['title'] ?? '');
    $pageCss = is_array($data['pageCss'] ?? null) ? $data['pageCss'] : [];
    $cdnCss = is_array($data['cdnCss'] ?? null) ? $data['cdnCss'] : [];
    $bodyClass = (string) ($data['bodyClass'] ?? '');
    $assetPrefix = (string) ($nav['assetPrefix'] ?? 'assets/');
    $siteHome = (string) ($nav['siteHome'] ?? './');
    $sitePrefix = (string) ($nav['sitePrefix'] ?? '');
    $brandIcon = (string) ($nav['brandIcon'] ?? '');
    $brandMain = (string) ($nav['brandMain'] ?? '');
    $brandAccent = (string) ($nav['brandAccent'] ?? '');
    $unreadMessages = (int) ($nav['unreadMessages'] ?? 0);
    $isInboxActive = (string) ($nav['isInboxActive'] ?? '');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="renderer" content="webkit">
  <title><?= View::e($title) ?></title>
  <meta name="keywords" content="<?= View::e($conf['keywords'] ?? '') ?>">
  <meta name="description" content="<?= View::e($conf['description'] ?? '') ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="format-detection" content="telephone=no">
  <meta name="csrf-token" content="<?= View::e($data['csrfToken'] ?? '') ?>">
  <script src="<?= View::e(Asset::url('js/theme-init.js', $assetPrefix)) ?>"></script>
  <link href="<?= View::e(Asset::cdn('font_awesome_css')) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::cdn('bootstrap_css')) ?>" rel="stylesheet">
  <?php foreach ($cdnCss as $cdnKey): ?>
  <link href="<?= View::e(Asset::cdn((string) $cdnKey)) ?>" rel="stylesheet">
  <?php endforeach; ?>
  <link href="<?= View::e(Asset::url('css/base/reset.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/base/components.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/base/responsive.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/base/utilities.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/ol-ui/layout.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/ol-ui/controls.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/layer-theme.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/tokens.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/layout.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/components.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/controls.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/dark.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/responsive.css', $assetPrefix)) ?>" rel="stylesheet">
  <?php if ($isInboxActive === 'active'): ?>
  <link href="<?= View::e(Asset::url('css/verify.css', $assetPrefix)) ?>" rel="stylesheet">
  <?php endif; ?>
  <?php foreach ($pageCss as $cssFile): ?>
  <link href="<?= View::e(Asset::url('css/' . (string) $cssFile, $assetPrefix)) ?>" rel="stylesheet">
  <?php endforeach; ?>
  <script src="<?= View::e(Asset::cdn('jquery_js')) ?>"></script>
  <script src="<?= View::e(Asset::url('js/csrf-setup.js', $assetPrefix)) ?>"></script>
</head>
<body class="<?= View::e($bodyClass) ?>">
<div id="cb-page-container">
  <header id="cb-header">
    <div class="cb-header-inner">
      <div class="cb-header-left">
        <div class="cb-brand-group">
          <a class="cb-brand" href="<?= View::e($siteHome) ?>">
            <?php if ($brandIcon !== ''): ?><i class="fa <?= View::e($brandIcon) ?> cb-brand-icon"></i><?php endif; ?>
            <span><?= View::e($brandMain) ?><?php if ($brandAccent !== ''): ?><span class="cb-brand-accent"><?= View::e($brandAccent) ?></span><?php endif; ?></span>
          </a>
        </div>
        <nav class="cb-nav" aria-label="主导航">
          <a class="<?= View::e($nav['isHomeActive'] ?? '') ?>" href="<?= View::e($siteHome) ?>">首页</a>
          <a class="<?= View::e($nav['isSquareActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>square.php">文件广场</a>
          <?php if (!Auth::isUser()): ?>
          <a class="<?= View::e($nav['isTourActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>tour/index.php">游客中心</a>
          <?php else: ?>
          <a class="<?= View::e($nav['isDiskActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/disk.php">我的网盘</a>
          <a class="<?= View::e($nav['isSharesActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/shares.php">我的分享</a>
          <a class="<?= View::e($nav['isRecycleActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/recycle.php">回收站</a>
          <a class="<?= View::e($nav['isCenterActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/user_center.php">个人中心</a>
          <a class="<?= View::e($nav['isInboxActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/inbox.php">消息<?php if ($unreadMessages > 0): ?><span class="cb-nav-count"><?= $unreadMessages ?></span><?php endif; ?></a>
          <?php endif; ?>
        </nav>
      </div>
      <div class="cb-header-actions">
        <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn" id="cbDarkToggle" aria-label="切换到深色模式" title="切换到深色模式">
          <i class="fa fa-moon-o cb-theme-icon cb-theme-icon-light"></i>
          <i class="fa fa-sun-o cb-theme-icon cb-theme-icon-dark"></i>
        </button>
        <a class="cb-btn cb-btn-alt-secondary cb-header-upload" href="<?= View::e($sitePrefix) ?>upload.php">
          <i class="fa fa-cloud-upload cb-icon-muted"></i>
          <span>上传文件</span>
        </a>
        <?php if (Auth::isUser()): ?>
        <form method="post" action="<?= View::e($sitePrefix) ?>user/login.php" data-confirm="是否确定退出登录？">
          <input type="hidden" name="csrf_token" value="<?= View::e($data['csrfToken'] ?? '') ?>">
          <input type="hidden" name="logout" value="1">
          <button type="submit" class="cb-btn cb-btn-alt-secondary cb-header-console">
            <i class="fa fa-sign-out cb-icon-muted"></i>
            <span>退出登录</span>
          </button>
        </form>
        <?php elseif (!empty($conf['userlogin'])): ?>
        <a class="cb-btn cb-btn-alt-primary cb-header-console" href="<?= View::e($sitePrefix) ?>user/login.php">
          <i class="fa fa-sign-in cb-icon-muted"></i>
          <span>登录</span>
        </a>
        <?php endif; ?>
        <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn cb-mobile-trigger" id="cbDrawerOpen" aria-label="打开导航菜单">
          <i class="fa fa-bars"></i>
        </button>
      </div>
    </div>
  </header>

  <div class="cb-drawer-backdrop" id="cbDrawerBackdrop"></div>
  <aside class="cb-mobile-drawer" id="cbMobileDrawer" aria-label="移动端菜单">
    <div class="cb-drawer-head">
      <a class="cb-brand" href="<?= View::e($siteHome) ?>">
        <?php if ($brandIcon !== ''): ?><i class="fa <?= View::e($brandIcon) ?> cb-brand-icon"></i><?php endif; ?>
        <span><?= View::e((string) ($nav['siteTitleRaw'] ?? '')) ?></span>
      </a>
      <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn" id="cbDrawerClose" aria-label="关闭菜单">
        <i class="fa fa-times"></i>
      </button>
    </div>
    <nav class="cb-drawer-nav">
      <a class="<?= View::e($nav['isHomeActive'] ?? '') ?>" href="<?= View::e($siteHome) ?>"><i class="fa fa-home"></i><span>首页</span></a>
      <a class="<?= View::e($nav['isSquareActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>square.php"><i class="fa fa-th-large"></i><span>文件广场</span></a>
      <?php if (!Auth::isUser()): ?>
      <a class="<?= View::e($nav['isTourActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>tour/index.php"><i class="fa fa-folder-open-o"></i><span>游客中心</span></a>
      <?php if (!empty($conf['userlogin'])): ?>
      <a class="<?= View::e($nav['isAuthEntryActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/login.php"><i class="fa fa-sign-in"></i><span>登录</span></a>
      <a href="<?= View::e($sitePrefix) ?>user/register.php"><i class="fa fa-user-plus"></i><span>注册</span></a>
      <?php endif; ?>
      <?php else: ?>
      <a class="<?= View::e($nav['isDiskActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/disk.php"><i class="fa fa-folder-open"></i><span>我的网盘</span></a>
      <a class="<?= View::e($nav['isSharesActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/shares.php"><i class="fa fa-share-alt"></i><span>我的分享</span></a>
      <a class="<?= View::e($nav['isRecycleActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/recycle.php"><i class="fa fa-trash-o"></i><span>回收站</span></a>
      <a class="<?= View::e($nav['isCenterActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/user_center.php"><i class="fa fa-user"></i><span>个人中心</span></a>
      <a class="<?= View::e($nav['isInboxActive'] ?? '') ?>" href="<?= View::e($sitePrefix) ?>user/inbox.php"><i class="fa fa-envelope-o"></i><span>消息<?php if ($unreadMessages > 0): ?> (<?= $unreadMessages ?>)<?php endif; ?></span></a>
      <?php endif; ?>
    </nav>
    <?php if (Auth::isUser()): ?>
    <div class="cb-drawer-foot">
      <form method="post" action="<?= View::e($sitePrefix) ?>user/login.php" data-confirm="是否确定退出登录？">
        <input type="hidden" name="csrf_token" value="<?= View::e($data['csrfToken'] ?? '') ?>">
        <input type="hidden" name="logout" value="1">
        <button type="submit" class="cb-btn cb-btn-alt-danger"><i class="fa fa-sign-out"></i><span>退出登录</span></button>
      </form>
    </div>
    <?php endif; ?>
  </aside>

  <main id="cb-main">
    <div class="main-content">
<?php
};
