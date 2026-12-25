<?php
@header('Content-Type: text/html; charset=UTF-8');
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$isUserRoute = (strpos($scriptName, '/user/') !== false);
$isTourRoute = (strpos($scriptName, '/tour/') !== false);
$isSubRoute = ($isUserRoute || $isTourRoute);
$assetPrefix = $isSubRoute ? '../assets/' : 'assets/';
$sitePrefix = $isSubRoute ? '../' : '';
$siteHome = $isSubRoute ? '../' : './';
$isHomePage = (!$isSubRoute && basename($scriptName, '.php') === 'index');
$siteTitleRaw = (string)($conf['title'] ?? '树洞网盘');
$titleLen = function_exists('mb_strlen') ? mb_strlen($siteTitleRaw, 'UTF-8') : strlen($siteTitleRaw);
if ($titleLen > 2 && function_exists('mb_substr')) {
    $brandMain = mb_substr($siteTitleRaw, 0, $titleLen - 2, 'UTF-8');
    $brandAccent = mb_substr($siteTitleRaw, -2, null, 'UTF-8');
} else {
    $brandMain = $siteTitleRaw;
    $brandAccent = '';
}
$brandIcon = trim((string)($conf['site_icon'] ?? ''));
$headerUnreadMessages = $islogin2 ? marketplace_unread_messages($uid) : 0;
$sourcePage = isset($_GET['from']) ? (string)$_GET['from'] : '';
$isHomeActive = (!$isSubRoute && checkIfActive('index') === 'active') ? 'active' : '';
$isSquareActive = ((!$isSubRoute && checkIfActive('square') === 'active') || (!$isSubRoute && $sourcePage === 'square')) ? 'active' : '';
$isTourActive = ($isTourRoute || checkIfActive('tour,mine') === 'active') ? 'active' : '';
$isDiskActive = (($isUserRoute && checkIfActive('disk') === 'active') || $sourcePage === 'disk') ? 'active' : '';
$isSharesActive = ($isUserRoute && checkIfActive('shares') === 'active') ? 'active' : '';
$isRecycleActive = ($isUserRoute && checkIfActive('recycle') === 'active') ? 'active' : '';
$isCenterActive = ($isUserRoute && checkIfActive('user_center,quota,profile,redeem,security,wallet,webdav,shop,delay_payment') === 'active') ? 'active' : '';
$isInboxActive = ($isUserRoute && checkIfActive('inbox') === 'active') ? 'active' : '';
$isAuthEntryActive = ($isUserRoute && checkIfActive('login,register') === 'active') ? 'active' : '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="renderer" content="webkit">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title><?php echo htmlspecialchars((string)$title); ?></title>
  <meta name="keywords" content="<?php echo htmlspecialchars((string)($conf['keywords'] ?? '')); ?>">
  <meta name="description" content="<?php echo htmlspecialchars((string)($conf['description'] ?? '')); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="format-detection" content="telephone=no">
  <meta name="csrf-token" content="<?php echo htmlspecialchars((string)csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
  <script>
  (function() {
    try {
      var saved = localStorage.getItem('cb_dark_mode');
      if (saved === '1') {
        document.documentElement.classList.add('cb-dark');
      }
    } catch (e) {}
  })();
  </script>
  <link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet">
  <link href="https://s4.zstatic.net/ajax/libs/twitter-bootstrap/3.4.1/css/bootstrap.min.css" rel="stylesheet">
  <?php if(!empty($is_file)){ ?><link rel="stylesheet" href="https://s4.zstatic.net/ajax/libs/aplayer/1.10.1/APlayer.min.css"><link href="<?php echo asset_url('css/ckplayer.css', $assetPrefix); ?>" rel="stylesheet"><?php } ?>
  <link href="<?php echo asset_url('css/style.css', $assetPrefix); ?>" rel="stylesheet">
  <link href="<?php echo asset_url('css/ol-ui.css', $assetPrefix); ?>" rel="stylesheet">
  <link href="<?php echo asset_url('css/layer-theme.css', $assetPrefix); ?>" rel="stylesheet">
  <link href="<?php echo asset_url('css/codebase-theme.css', $assetPrefix); ?>" rel="stylesheet">
  <?php if($isInboxActive): ?><link href="<?php echo asset_url('css/verify.css', $assetPrefix); ?>" rel="stylesheet"><?php endif; ?>
  <?php if (!empty($pageCss)) { foreach ((array) $pageCss as $pageCssFile) { ?>
  <link href="<?php echo asset_url('css/' . $pageCssFile, $assetPrefix); ?>" rel="stylesheet">
  <?php } } ?>
  <script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script>
  <script src="<?php echo asset_url('js/csrf-setup.js', $assetPrefix); ?>"></script>
</head>
<?php
$bodyClass = $isHomePage ? 'is-home' : 'is-inner';
if (!empty($bodyClassExtra)) {
  $bodyClass .= ' ' . trim((string)$bodyClassExtra);
}
?>
<body class="<?php echo htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8'); ?>">
<div id="cb-page-container">
  <header id="cb-header">
    <div class="cb-header-inner">
      <div class="cb-header-left">
        <div class="cb-brand-group">
          <a class="cb-brand" href="<?php echo $siteHome; ?>">
            <?php if($brandIcon !== ''): ?><i class="fa <?php echo htmlspecialchars($brandIcon); ?> cb-brand-icon"></i><?php endif; ?>
            <span><?php echo htmlspecialchars($brandMain); ?><?php if($brandAccent !== ''): ?><span class="cb-brand-accent"><?php echo htmlspecialchars($brandAccent); ?></span><?php endif; ?></span>
          </a>
        </div>
        <nav class="cb-nav" aria-label="主导航">
          <a class="<?php echo $isHomeActive; ?>" href="<?php echo $siteHome; ?>">首页</a>
          <a class="<?php echo $isSquareActive; ?>" href="<?php echo $sitePrefix; ?>square.php">文件广场</a>
          <?php if(!$islogin2): ?>
          <a class="<?php echo $isTourActive; ?>" href="<?php echo $sitePrefix; ?>tour/index.php">游客中心</a>
          <?php else: ?>
          <a class="<?php echo $isDiskActive; ?>" href="<?php echo $sitePrefix; ?>user/disk.php">我的网盘</a>
          <a class="<?php echo $isSharesActive; ?>" href="<?php echo $sitePrefix; ?>user/shares.php">我的分享</a>
          <a class="<?php echo $isRecycleActive; ?>" href="<?php echo $sitePrefix; ?>user/recycle.php">回收站</a>
          <a class="<?php echo $isCenterActive; ?>" href="<?php echo $sitePrefix; ?>user/user_center.php">个人中心</a>
          <a class="<?php echo $isInboxActive; ?>" href="<?php echo $sitePrefix; ?>user/inbox.php">消息<?php if($headerUnreadMessages): ?><span class="cb-nav-count"><?php echo (int)$headerUnreadMessages; ?></span><?php endif; ?></a>
          <?php endif; ?>
        </nav>
      </div>
      <div class="cb-header-actions">
        <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn" id="cbDarkToggle" aria-label="切换到深色模式" title="切换到深色模式">
          <i class="fa fa-moon-o cb-theme-icon cb-theme-icon-light"></i>
          <i class="fa fa-sun-o cb-theme-icon cb-theme-icon-dark"></i>
        </button>
        <a class="cb-btn cb-btn-alt-secondary cb-header-upload" href="<?php echo $sitePrefix; ?>upload.php">
          <i class="fa fa-cloud-upload cb-icon-muted"></i>
          <span>上传文件</span>
        </a>
        <?php if($islogin2): ?>
        <a class="cb-btn cb-btn-alt-secondary cb-header-console" href="<?php echo $sitePrefix; ?>user/login.php?logout=1" onclick="return confirm('是否确定退出登录？')">
          <i class="fa fa-sign-out cb-icon-muted"></i>
          <span>退出登录</span>
        </a>
        <?php elseif(!empty($conf['userlogin'])): ?>
        <a class="cb-btn cb-btn-alt-primary cb-header-console" href="<?php echo $sitePrefix; ?>user/login.php">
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
      <a class="cb-brand" href="<?php echo $siteHome; ?>">
        <?php if($brandIcon !== ''): ?><i class="fa <?php echo htmlspecialchars($brandIcon); ?> cb-brand-icon"></i><?php endif; ?>
        <span><?php echo htmlspecialchars($siteTitleRaw); ?></span>
      </a>
      <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn" id="cbDrawerClose" aria-label="关闭菜单">
        <i class="fa fa-times"></i>
      </button>
    </div>
    <nav class="cb-drawer-nav">
      <a class="<?php echo $isHomeActive; ?>" href="<?php echo $siteHome; ?>"><i class="fa fa-home"></i><span>首页</span></a>
      <a class="<?php echo $isSquareActive; ?>" href="<?php echo $sitePrefix; ?>square.php"><i class="fa fa-th-large"></i><span>文件广场</span></a>
      <?php if(!$islogin2): ?>
      <a class="<?php echo $isTourActive; ?>" href="<?php echo $sitePrefix; ?>tour/index.php"><i class="fa fa-folder-open-o"></i><span>游客中心</span></a>
      <?php if(!empty($conf['userlogin'])): ?>
      <a class="<?php echo $isAuthEntryActive; ?>" href="<?php echo $sitePrefix; ?>user/login.php"><i class="fa fa-sign-in"></i><span>登录</span></a>
      <a href="<?php echo $sitePrefix; ?>user/register.php"><i class="fa fa-user-plus"></i><span>注册</span></a>
      <?php endif; ?>
      <?php else: ?>
      <a class="<?php echo $isDiskActive; ?>" href="<?php echo $sitePrefix; ?>user/disk.php"><i class="fa fa-folder-open"></i><span>我的网盘</span></a>
      <a class="<?php echo $isSharesActive; ?>" href="<?php echo $sitePrefix; ?>user/shares.php"><i class="fa fa-share-alt"></i><span>我的分享</span></a>
      <a class="<?php echo $isRecycleActive; ?>" href="<?php echo $sitePrefix; ?>user/recycle.php"><i class="fa fa-trash-o"></i><span>回收站</span></a>
      <a class="<?php echo $isCenterActive; ?>" href="<?php echo $sitePrefix; ?>user/user_center.php"><i class="fa fa-user"></i><span>个人中心</span></a>
      <a class="<?php echo $isInboxActive; ?>" href="<?php echo $sitePrefix; ?>user/inbox.php"><i class="fa fa-envelope-o"></i><span>消息<?php echo $headerUnreadMessages ? ' (' . (int)$headerUnreadMessages . ')' : ''; ?></span></a>
      <?php endif; ?>
    </nav>
    <?php if($islogin2): ?>
    <div class="cb-drawer-foot">
      <a class="cb-btn cb-btn-alt-danger" href="<?php echo $sitePrefix; ?>user/login.php?logout=1" onclick="return confirm('是否确定退出登录？')"><i class="fa fa-sign-out"></i><span>退出登录</span></a>
    </div>
    <?php endif; ?>
  </aside>

  <main id="cb-main">
    <div class="main-content">
