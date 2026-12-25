<?php

define('IN_ADMIN', true);
include("../includes/common.php");
$csrf_token = csrf_token();
$title='系统设置';
$pageCss = ['admin-set.css'];
include './head.php';
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");

$mod=isset($_GET['mod'])?(string)$_GET['mod']:'site';


$page_titles = [
    'site' => '网站信息设置',
    'user' => '用户登录设置',
    'security' => '安全验证设置',
    'traffic' => '流量与配额设置',
    'file' => '文件上传设置',
    'green' => '图片检测设置',
    'api' => '系统 API 设置',
    'iptype' => 'IP地址设置',
    'account' => '账号管理设置',
    'announcement' => '用户中心公告管理',
    'tour' => '游客中心公告设置'
];
if (!isset($page_titles[$mod])) {
    $mod = 'site';
}
$current_title = $page_titles[$mod];
?>
<div class="container">
    
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-cog"></i></div>
            <h1><?php echo $current_title; ?></h1>
        </div>
    </div>

    
    <div class="settings-content">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
        
        <?php require __DIR__ . '/views/settings/' . $mod . '.php'; ?>
    </div>
</div>

<script src="<?php echo asset_url('js/admin-set.js', '../assets/'); ?>"></script>

</body>
</html>

