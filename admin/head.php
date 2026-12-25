<?php
@header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="zh-cn">
<head>
  <meta charset="utf-8"/>
  <meta name="renderer" content="webkit">
  <meta name="viewport" content="width=device-width,height=device-height,initial-scale=1.0,maximum-scale=1.0,user-scalable=no">
  <meta name="csrf-token" content="<?php echo htmlspecialchars((string)csrf_token(), ENT_QUOTES, 'UTF-8'); ?>"/>
  <title><?php echo $title ?></title>
  <link href="https://s4.zstatic.net/ajax/libs/twitter-bootstrap/3.4.1/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"/>
  <link href="<?php echo asset_url('css/bootstrap-table.css', '../assets/'); ?>" rel="stylesheet"/>
  <link href="<?php echo asset_url('css/admin/base.css', '../assets/'); ?>" rel="stylesheet"/>
  <link href="<?php echo asset_url('css/admin/layout-components.css', '../assets/'); ?>" rel="stylesheet"/>
  <link href="<?php echo asset_url('css/admin/tables-modals.css', '../assets/'); ?>" rel="stylesheet"/>
  <link href="<?php echo asset_url('css/admin/responsive-grid.css', '../assets/'); ?>" rel="stylesheet"/>
  <link href="<?php echo asset_url('css/admin/dashboard-modules.css', '../assets/'); ?>" rel="stylesheet"/>
  <link href="<?php echo asset_url('css/layer-theme.css', '../assets/'); ?>" rel="stylesheet"/>
<?php if (!empty($pageCss)) { foreach ((array) $pageCss as $pageCssFile) { ?>
  <link href="<?php echo asset_url('css/' . $pageCssFile, '../assets/'); ?>" rel="stylesheet"/>
<?php } } ?>
  <link href="<?php echo asset_url('css/admin-select.css', '../assets/'); ?>" rel="stylesheet"/>
  <script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script>
  <script src="<?php echo asset_url('js/csrf-setup.js', '../assets/'); ?>"></script>
  <script src="https://s4.zstatic.net/ajax/libs/twitter-bootstrap/3.4.1/js/bootstrap.min.js"></script>
  <script src="https://s4.zstatic.net/ajax/libs/layer/3.5.1/layer.js"></script>
</head>
<body <?php if($islogin==1) echo 'class="admin-logged-in"'; ?>>
<?php if($islogin==1){

$current_page = basename($_SERVER['PHP_SELF'], '.php');
$current_mod = isset($_GET['mod']) ? $_GET['mod'] : '';
$navActive = function ($page, $mod = null) use ($current_page, $current_mod) {
  if ($current_page !== $page) return '';
  if ($mod === null) return $current_mod === '' ? 'active' : '';
  return $current_mod === $mod ? 'active' : '';
};
?>
  
  <nav class="navbar navbar-fixed-top admin-topbar">
    <div class="topbar-container">
      <div class="topbar-left">
        <button type="button" class="sidebar-toggle" id="sidebarToggle" title="切换侧边栏">
          <i class="fa fa-bars"></i>
        </button>
        <a class="topbar-brand" href="./"><?php if(!empty($conf['site_icon'])): ?><i class="fa <?php echo htmlspecialchars($conf['site_icon']); ?>"></i><?php endif; ?> <?php echo htmlspecialchars($conf['title']); ?></a>
      </div>
      <div class="topbar-right">
        <a href="./login.php?logout=1" class="logout-btn" onclick="return confirm('是否确定退出登录？')" title="退出登录">
          <i class="fa fa-sign-out"></i>
          <span class="logout-text">退出</span>
        </a>
      </div>
    </div>
  </nav>

  
  <aside class="admin-sidebar" id="adminSidebar">
    <nav class="sidebar-nav">
      <ul class="sidebar-menu">
        <li class="sidebar-item <?php echo checkIfActive('index');?>">
          <a href="./" class="sidebar-link">
            <i class="fa fa-home"></i>
            <span class="sidebar-text">后台首页</span>
          </a>
        </li>
        
        <li class="sidebar-item <?php echo checkIfActive('file');?>">
          <a href="./file.php" class="sidebar-link">
            <i class="fa fa-folder-open"></i>
            <span class="sidebar-text">文件管理</span>
          </a>
        </li>
        
        <li class="sidebar-item <?php echo checkIfActive('user');?>">
          <a href="./user.php" class="sidebar-link">
            <i class="fa fa-users"></i>
            <span class="sidebar-text">用户管理</span>
          </a>
        </li>
        
        <li class="sidebar-item <?php echo checkIfActive('card');?>">
          <a href="./card.php" class="sidebar-link">
            <i class="fa fa-gift"></i>
            <span class="sidebar-text">卡密管理</span>
          </a>
        </li>
        
        <li class="sidebar-item <?php echo checkIfActive('traffic');?>">
          <a href="./traffic.php" class="sidebar-link">
            <i class="fa fa-bar-chart"></i>
            <span class="sidebar-text">流量监控</span>
          </a>
        </li>
        <li class="sidebar-item <?php echo checkIfActive('shop');?>">
          <a href="./shop.php" class="sidebar-link">
            <i class="fa fa-shopping-bag"></i>
            <span class="sidebar-text">套餐管理</span>
          </a>
        </li>
        <li class="sidebar-item <?php echo checkIfActive('orders');?>">
          <a href="./orders.php" class="sidebar-link">
            <i class="fa fa-list-alt"></i>
            <span class="sidebar-text">订单管理</span>
          </a>
        </li>
        <li class="sidebar-item <?php echo checkIfActive('messages');?>">
          <a href="./messages.php" class="sidebar-link">
            <i class="fa fa-envelope"></i>
            <span class="sidebar-text">用户消息</span>
          </a>
        </li>        <li class="sidebar-item <?php echo checkIfActive('file_orders');?>">
          <a href="./file_orders.php" class="sidebar-link">
            <i class="fa fa-lock"></i>
            <span class="sidebar-text">付费文件订单</span>
          </a>
        </li>        <li class="sidebar-item <?php echo checkIfActive('withdrawals');?>">
          <a href="./withdrawals.php" class="sidebar-link">
            <i class="fa fa-credit-card"></i>
            <span class="sidebar-text">提现审核</span>
          </a>
        </li>
        
        <li class="sidebar-item <?php echo checkIfActive('ipban');?>">
          <a href="./ipban.php" class="sidebar-link">
            <i class="fa fa-ban"></i>
            <span class="sidebar-text">IP封禁管理</span>
          </a>
        </li>
        
        <li class="sidebar-item has-submenu <?php echo checkIfActive('set,set_stor,set_email,payment,recycle_cron,operations');?>">
          <a href="javascript:void(0);" class="sidebar-link">
            <i class="fa fa-cog"></i>
            <span class="sidebar-text">系统设置</span>
            <i class="fa fa-angle-right submenu-arrow"></i>
          </a>
          <ul class="submenu">
            <li class="<?php echo $navActive('set','site'); ?>"><a href="./set.php?mod=site"><i class="fa fa-globe"></i> 网站信息设置</a></li>
            <li class="<?php echo $navActive('set','user'); ?>"><a href="./set.php?mod=user"><i class="fa fa-user"></i> 用户登录设置</a></li>
            <li class="<?php echo $navActive('set','security'); ?>"><a href="./set.php?mod=security"><i class="fa fa-shield"></i> 安全验证设置</a></li>
            <li class="<?php echo $navActive('set','traffic'); ?>"><a href="./set.php?mod=traffic"><i class="fa fa-tachometer"></i> 配额与流量设置</a></li>
            <li class="<?php echo $navActive('set_stor'); ?>"><a href="./set_stor.php"><i class="fa fa-database"></i> 存储类型设置</a></li>
            <li class="<?php echo $navActive('set_email'); ?>"><a href="./set_email.php"><i class="fa fa-envelope"></i> 邮箱配置</a></li>
            <li class="<?php echo $navActive('payment'); ?>"><a href="./payment.php"><i class="fa fa-credit-card"></i> 支付配置</a></li>
            <li class="<?php echo $navActive('set','file'); ?>"><a href="./set.php?mod=file"><i class="fa fa-upload"></i> 文件上传设置</a></li>
            <li class="<?php echo $navActive('set','green'); ?>"><a href="./set.php?mod=green"><i class="fa fa-shield"></i> 图片检测设置</a></li>
            <li class="<?php echo $navActive('set','api'); ?>"><a href="./set.php?mod=api"><i class="fa fa-code"></i> 系统 API 设置</a></li>
            <li class="<?php echo $navActive('set','iptype'); ?>"><a href="./set.php?mod=iptype"><i class="fa fa-map-marker"></i> IP地址设置</a></li>
            <li class="<?php echo $navActive('set','announcement'); ?>"><a href="./set.php?mod=announcement"><i class="fa fa-bullhorn"></i> 用户中心公告</a></li>
            <li class="<?php echo $navActive('set','tour'); ?>"><a href="./set.php?mod=tour"><i class="fa fa-user-secret"></i> 游客中心公告</a></li>
            <li class="<?php echo $navActive('set','account'); ?>"><a href="./set.php?mod=account"><i class="fa fa-lock"></i> 管理账号设置</a></li>
            <li class="<?php echo $navActive('recycle_cron'); ?>"><a href="./recycle_cron.php"><i class="fa fa-clock-o"></i> 回收站清理任务</a></li>
            <li class="<?php echo $navActive('operations'); ?>"><a href="./operations.php"><i class="fa fa-heartbeat"></i> 运营核对</a></li>
            <li class="divider"></li>
            <li class="<?php echo $navActive('update'); ?>"><a href="./update.php"><i class="fa fa-refresh"></i> 检查系统更新</a></li>
          </ul>
        </li>
      </ul>
    </nav>
    <div class="sidebar-footer">
      <span>树洞网盘</span>
    </div>
  </aside>

  
  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <script src="<?php echo asset_url('js/admin-sidebar.js', '../assets/'); ?>"></script>
  <script src="<?php echo asset_url('js/cb-select.js', '../assets/'); ?>"></script>
  <script src="<?php echo asset_url('js/admin-reject.js', '../assets/'); ?>"></script>
<?php }?>


