<?php
require_once __DIR__ . '/../includes/common.php';

if(!$conf['userlogin']){
    @header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('未开启用户系统');window.location.href='./';</script>");
}

if(!$islogin2){
    @header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('请先登录');window.location.href='login.php';</script>");
}


$emailVerify = new \lib\EmailVerify();
$emailSender = new \lib\EmailSender();
$emailEnabled = $emailSender->isReady();

if($_SERVER['REQUEST_METHOD'] == 'POST'){
    @header('Content-Type: application/json; charset=UTF-8');
    
    if(!checkRefererHost())exit(json_encode(['code'=>-1, 'msg'=>'请求来源非法']));
    
    $action = isset($_POST['action'])?$_POST['action']:exit('{"code":-1,"msg":"缺少操作参数"}');
    $csrf_token = (string) ($_POST['csrf_token'] ?? '');
    
    if(!csrf_verify($csrf_token)){
        exit(json_encode(['code'=>-1, 'msg'=>'请求验证失败，请刷新页面重试']));
    }
    
    switch($action){
        case 'update_profile':
            $nickname = trim($_POST['nickname']);
            $email = trim($_POST['email']);
            
            if(empty($nickname)){
                exit(json_encode(['code'=>-1, 'msg'=>'昵称不能为空']));
            }
            if(mb_strlen($nickname, 'UTF-8') > 20){
                exit(json_encode(['code'=>-1, 'msg'=>'昵称不能超过20个字符']));
            }
            
            if(!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)){
                exit(json_encode(['code'=>-1, 'msg'=>'邮箱格式不正确']));
            }
            
            if(!empty($email) && $email != $userrow['email']){
                if($DB->getRow("SELECT * FROM pre_user WHERE email=:email AND uid!=:uid", [':email'=>$email, ':uid'=>$uid])){
                    exit(json_encode(['code'=>-1, 'msg'=>'邮箱已被其他用户使用']));
                }
            }
            
            $result = $DB->exec("UPDATE pre_user SET nickname=:nickname, email=:email WHERE uid=:uid", [
                ':nickname' => $nickname,
                ':email' => $email,
                ':uid' => $uid
            ]);
            
            if($result){
                $new_csrf = csrf_token();
                exit(json_encode(['code'=>0, 'msg'=>'资料更新成功', 'new_csrf'=>$new_csrf]));
            } else {
                exit(json_encode(['code'=>-1, 'msg'=>'更新失败：'.$DB->error()]));
            }
            break;
            
        case 'change_password':
            $old_password = $_POST['old_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            if(empty($old_password) || empty($new_password) || empty($confirm_password)){
                exit(json_encode(['code'=>-1, 'msg'=>'请填写完整密码信息']));
            }
            
            if(!password_verify($old_password, $userrow['password'])){
                exit(json_encode(['code'=>-1, 'msg'=>'原密码错误']));
            }
            
            if(strlen($new_password) < 6){
                exit(json_encode(['code'=>-1, 'msg'=>'新密码长度不能少于6位']));
            }
            
            if($new_password != $confirm_password){
                exit(json_encode(['code'=>-1, 'msg'=>'两次输入的新密码不一致']));
            }
            
            $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $result = $DB->exec("UPDATE pre_user SET password=:password WHERE uid=:uid", [
                ':password' => $new_password_hash,
                ':uid' => $uid
            ]);
            
            if($result){
                $new_csrf = csrf_token();
                setcookie("user_token", "", [
                    'expires' => time() - 1,
                    'path' => '/',
                    'secure' => is_https(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
                exit(json_encode(['code'=>0, 'msg'=>'密码修改成功，请重新登录', 'redirect'=>'login.php', 'new_csrf'=>$new_csrf]));
            } else {
                exit(json_encode(['code'=>-1, 'msg'=>'密码修改失败：'.$DB->error()]));
            }
            break;
            
        case 'bind_social':
            $type = $_POST['social_type'];
            if(!in_array($type, ['qq', 'wx'])){
                exit(json_encode(['code'=>-1, 'msg'=>'无效的第三方类型']));
            }
            $field = $type.'_openid';
            if(!empty($userrow[$field])){
                exit(json_encode(['code'=>-1, 'msg'=>'您已经绑定了该账号']));
            }
            $_SESSION['bind_mode'] = 'bind';
            exit(json_encode(['code'=>0, 'msg'=>'准备绑定', 'action'=>'redirect', 'type'=>$type]));
            break;
            
        case 'unbind_social':
            $type = $_POST['social_type'];
            if(!in_array($type, ['qq', 'wx'])){
                exit(json_encode(['code'=>-1, 'msg'=>'无效的第三方类型']));
            }
            $field = $type === 'qq' ? 'qq_openid' : 'wx_openid';
            if(empty($userrow[$field])){
                exit(json_encode(['code'=>-1, 'msg'=>'您尚未绑定该账号']));
            }
            $sql = $type === 'qq'
                ? "UPDATE pre_user SET qq_openid=NULL WHERE uid=:uid"
                : "UPDATE pre_user SET wx_openid=NULL WHERE uid=:uid";
            $result = $DB->exec($sql, [':uid'=>$uid]);
            if($result){
                $new_csrf = csrf_token();
                exit(json_encode(['code'=>0, 'msg'=>'解绑成功', 'new_csrf'=>$new_csrf]));
            } else {
                exit(json_encode(['code'=>-1, 'msg'=>'解绑失败：'.$DB->error()]));
            }
            break;

        case 'send_bind_code':
            if(!$emailEnabled){
                exit(json_encode(['code'=>-1, 'msg'=>'邮件功能未启用']));
            }
            
            $email = trim($_POST['email']);
            
            if(empty($email)){
                exit(json_encode(['code'=>-1, 'msg'=>'请输入邮箱地址']));
            }
            
            if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
                exit(json_encode(['code'=>-1, 'msg'=>'邮箱格式不正确']));
            }
            
            if($emailVerify->isEmailBoundByOther($email, $uid)){
                exit(json_encode(['code'=>-1, 'msg'=>'该邮箱已被其他用户绑定']));
            }
            
            $result = $emailVerify->sendCode($email, 'bind', $uid);
            exit(json_encode($result));
            break;
            
        case 'bind_email':
            if(!$emailEnabled){
                exit(json_encode(['code'=>-1, 'msg'=>'邮件功能未启用']));
            }
            
            $email = trim($_POST['email']);
            $code = trim($_POST['code']);
            
            if(empty($email) || empty($code)){
                exit(json_encode(['code'=>-1, 'msg'=>'请填写完整信息']));
            }
            
            if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
                exit(json_encode(['code'=>-1, 'msg'=>'邮箱格式不正确']));
            }
            
            if($emailVerify->isEmailBoundByOther($email, $uid)){
                exit(json_encode(['code'=>-1, 'msg'=>'该邮箱已被其他用户绑定']));
            }
            
            $verifyResult = $emailVerify->verifyCode($email, $code, 'bind', $uid);
            if($verifyResult['code'] !== 0){
                exit(json_encode(['code'=>-1, 'msg'=>'验证码错误或已过期']));
            }
            
            $result = $DB->exec("UPDATE pre_user SET email=:email WHERE uid=:uid", [
                ':email' => $email,
                ':uid' => $uid
            ]);
            
            if($result){
                $new_csrf = csrf_token();
                exit(json_encode(['code'=>0, 'msg'=>'邮箱绑定成功', 'new_csrf'=>$new_csrf]));
            } else {
                exit(json_encode(['code'=>-1, 'msg'=>'邮箱绑定失败：'.$DB->error()]));
            }
            break;
            
        case 'send_unbind_code':
            if(!$emailEnabled){
                exit(json_encode(['code'=>-1, 'msg'=>'邮件功能未启用']));
            }
            
            $email = trim($_POST['email']);
            
            if(empty($email)){
                exit(json_encode(['code'=>-1, 'msg'=>'请输入邮箱地址']));
            }
            
            if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
                exit(json_encode(['code'=>-1, 'msg'=>'邮箱格式不正确']));
            }
            
            if($email != $userrow['email']){
                exit(json_encode(['code'=>-1, 'msg'=>'请输入您当前绑定的邮箱地址']));
            }
            
            $result = $emailVerify->sendCode($email, 'unbind', $uid);
            exit(json_encode($result));
            break;
            
        case 'unbind_email':
            if(!$emailEnabled){
                exit(json_encode(['code'=>-1, 'msg'=>'邮件功能未启用']));
            }
            
            $email = trim($_POST['email']);
            $code = trim($_POST['code']);
            
            if(empty($email) || empty($code)){
                exit(json_encode(['code'=>-1, 'msg'=>'请填写完整信息']));
            }
            
            if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
                exit(json_encode(['code'=>-1, 'msg'=>'邮箱格式不正确']));
            }
            
            if($email != $userrow['email']){
                exit(json_encode(['code'=>-1, 'msg'=>'请输入您当前绑定的邮箱地址']));
            }
            
            $verifyResult = $emailVerify->verifyCode($email, $code, 'unbind', $uid);
            if($verifyResult['code'] !== 0){
                exit(json_encode(['code'=>-1, 'msg'=>'验证码错误或已过期']));
            }
            
            $result = $DB->exec("UPDATE pre_user SET email='' WHERE uid=:uid", [
                ':uid' => $uid
            ]);
            
            if($result){
                $new_csrf = csrf_token();
                exit(json_encode(['code'=>0, 'msg'=>'邮箱解绑成功', 'new_csrf'=>$new_csrf]));
            } else {
                exit(json_encode(['code'=>-1, 'msg'=>'邮箱解绑失败：'.$DB->error()]));
            }
            break;

        case 'redeem_card':
            $card_code = trim($_POST['card_code']);
            if(empty($card_code)){
                exit(json_encode(['code'=>-1, 'msg'=>'请输入卡密代码']));
            }
            $result = redeem_card($card_code, $uid);
            if(isset($result['code']) && $result['code'] === 0){
                $new_csrf = csrf_token();
                $result['new_csrf'] = $new_csrf;
                $info = get_user_resource_info($uid);
                if($info){
                    $result['resource_info'] = $info;
                }
            }
            exit(json_encode($result));
            break;
        
        case 'get_resource':
            $info = get_user_resource_info($uid);
            if($info){
                exit(json_encode(['code'=>0, 'data'=>$info]));
            }else{
                exit(json_encode(['code'=>-1, 'msg'=>'无法获取资源信息']));
            }
            break;
    }
}

$allowedCenterViews = ['dashboard', 'quota', 'profile', 'redeem', 'security'];
$center_view = isset($_GET['view']) ? (string)$_GET['view'] : 'dashboard';
if (!in_array($center_view, $allowedCenterViews, true)) {
    $center_view = 'dashboard';
}
$centerViewMeta = [
    'quota' => ['资源配额', '查看存储空间、流量与使用情况'],
    'profile' => ['个人资料', '管理头像、昵称与联系方式'],
    'redeem' => ['卡密兑换', '兑换存储空间与会员权益'],
    'security' => ['账号安全', '修改密码并管理账号绑定'],
];

$title = ($center_view === 'dashboard' ? '个人中心' : $centerViewMeta[$center_view][0]) . ' - ' . $conf['title'];
include SYSTEM_ROOT.'header.php';

$csrf_token = csrf_token();

$qq_bound = !empty($userrow['qq_openid']);
$wx_bound = !empty($userrow['wx_openid']);
$email_bound = !empty($userrow['email']);
$resource_info = get_user_resource_info($uid);

$announcements = [];
try {
    $announcements = $DB->getAll("SELECT * FROM pre_user_announcement WHERE status=1 AND (start_time IS NULL OR start_time <= NOW()) AND (end_time IS NULL OR end_time >= NOW()) ORDER BY sort DESC, id DESC LIMIT 10");
} catch (Exception $e) {
    $announcements = [];
}

$default_avatar = 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="35" r="20" fill="%23ccc"/><circle cx="50" cy="90" r="35" fill="%23ccc"/></svg>';
$default_avatar_png = '../assets/img/avatar.png';

$has_avatar = false;
if (!empty($userrow['faceimg'])) {
    $faceimg = $userrow['faceimg'];
    $is_default = false;
    if ($faceimg === './assets/img/avatar.png' || 
        $faceimg === 'assets/img/avatar.png' ||
        $faceimg === '/assets/img/avatar.png' ||
        $faceimg === $siteurl . 'assets/img/avatar.png' ||
        strpos($faceimg, 'avatar.png') !== false && (strpos($faceimg, 'assets/img/') !== false || strpos($faceimg, "assets\\img\\") !== false)) {
        $is_default = true;
    }
    $has_avatar = !$is_default;
}
$displayName = $userrow['nickname'] ?: $userrow['username'];
?>
<link rel="stylesheet" href="<?php echo asset_url('css/user_announcement.css', '../assets/'); ?>">
<link rel="stylesheet" href="<?php echo asset_url('css/user_center.css', '../assets/'); ?>">

<?php if ($center_view === 'dashboard'): ?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 32%; left: 82%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="center-hero-identity">
            <img class="center-hub-avatar" src="<?php echo $has_avatar ? htmlspecialchars($userrow['faceimg']) : $default_avatar_png; ?>" alt="<?php echo htmlspecialchars($displayName); ?> 的头像" onerror="this.src='<?php echo htmlspecialchars($default_avatar); ?>'">
            <div class="cb-page-hero-title">
                <span class="cb-eyebrow"><i class="fa fa-user-circle"></i> 账户管理</span>
                <h1>你好，<?php echo htmlspecialchars($displayName); ?><?php if(intval($userrow['level']) == 1): ?> <span class="center-hub-level">VIP</span><?php endif; ?></h1>
                <p>@<?php echo htmlspecialchars($userrow['username']); ?> · 在这里管理你的账号、配额与安全设置。</p>
            </div>
        </div>
    </div>
</section>
<?php else: ?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 32%; left: 82%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-sliders"></i> 账户管理</span>
            <h1><?php echo $centerViewMeta[$center_view][0]; ?></h1>
            <p><?php echo $centerViewMeta[$center_view][1]; ?></p>
        </div>
        <div class="cb-page-hero-actions">
            <a class="cb-btn cb-btn-alt-secondary" href="user_center.php"><i class="fa fa-angle-left cb-icon-muted"></i><span>返回个人中心</span></a>
        </div>
    </div>
</section>
<?php endif; ?>

<div class="cb-content user-center-page center-view-<?php echo $center_view; ?>">
    <?php if ($center_view !== 'dashboard'): ?>
    <?php $centerNavActive = $center_view; include __DIR__ . '/_center_nav.php'; ?>
    <?php endif; ?>
    <?php if ($center_view === 'dashboard'): ?>
    <?php if($resource_info): ?>
    <section class="center-metrics" aria-label="账户概览">
        <div class="center-metric-card">
            <span class="center-metric-icon is-corporate"><i class="fa fa-database"></i></span>
            <div class="center-metric-body">
                <strong class="center-metric-value"><?php echo size_format($resource_info['storage_used']); ?></strong>
                <span class="center-metric-label">已用存储 · 剩余 <strong class="center-metric-remaining"><?php echo $resource_info['storage_unlimited'] ? '无限制' : size_format($resource_info['storage_remaining']); ?></strong></span>
            </div>
        </div>
        <div class="center-metric-card">
            <span class="center-metric-icon is-pulse"><i class="fa fa-exchange"></i></span>
            <div class="center-metric-body">
                <strong class="center-metric-value"><?php echo size_format($resource_info['traffic_used']); ?></strong>
                <span class="center-metric-label">已用流量 · 剩余 <strong class="center-metric-remaining"><?php echo $resource_info['traffic_unlimited'] ? '无限制' : size_format($resource_info['traffic_remaining']); ?></strong></span>
            </div>
        </div>
        <div class="center-metric-card">
            <span class="center-metric-icon is-elegance"><i class="fa fa-shield"></i></span>
            <div class="center-metric-body">
                <strong class="center-metric-value"><?php echo intval($userrow['level']) == 1 ? 'VIP 会员' : '普通账号'; ?></strong>
                <span class="center-metric-label"><?php echo $email_bound ? '已绑定安全邮箱' : '尚未绑定安全邮箱'; ?></span>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if(!empty($announcements)): ?>
    <section class="cb-block center-dashboard-announcements" id="dashboardAnnouncementCarousel" aria-label="用户中心公告" data-announcement-carousel>
        <div class="cb-block-head center-announcements-heading">
            <span class="cb-block-title"><i class="fa fa-bullhorn center-heading-icon"></i> 用户中心公告</span>
            <div class="center-announcement-controls">
                <button type="button" class="center-announcement-nav" data-announcement-prev aria-label="上一条公告"><i class="fa fa-angle-left"></i></button>
                <small data-announcement-indicator>1/<?php echo count($announcements); ?></small>
                <button type="button" class="center-announcement-nav" data-announcement-next aria-label="下一条公告"><i class="fa fa-angle-right"></i></button>
            </div>
        </div>
        <div class="cb-block-body center-announcements-body">
            <div class="center-announcements-list">
                <?php foreach($announcements as $index => $ann): ?>
                <article class="center-announcement-card type-<?php echo intval($ann['type']); ?><?php echo $index===0?' is-active':''; ?>" data-announcement-item data-title="<?php echo htmlspecialchars($ann['title'], ENT_QUOTES, 'UTF-8'); ?>" data-content="<?php echo htmlspecialchars($ann['content'], ENT_QUOTES, 'UTF-8'); ?>" data-type="<?php echo intval($ann['type']); ?>" tabindex="0" role="button" aria-label="查看公告：<?php echo htmlspecialchars($ann['title'], ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="center-announcement-card-head">
                        <span class="center-announcement-type"><?php echo intval($ann['type'])===3?'紧急':(intval($ann['type'])===2?'重要':'公告'); ?></span>
                        <h2><?php echo htmlspecialchars($ann['title']); ?></h2>
                    </div>
                    <div class="center-announcement-preview"><?php echo strip_tags($ann['content']); ?></div>
                    <span class="center-announcement-more">点击查看详情 <i class="fa fa-angle-right"></i></span>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <div class="dashboard-announcement-modal-overlay" id="dashboardAnnouncementModal" aria-hidden="true">
        <div class="dashboard-announcement-modal" role="dialog" aria-modal="true" aria-labelledby="dashboardAnnouncementTitle">
            <div class="dashboard-announcement-modal-header">
                <div>
                    <span id="dashboardAnnouncementBadge" class="dashboard-announcement-badge"></span>
                    <h2 id="dashboardAnnouncementTitle">公告</h2>
                </div>
                <button type="button" id="dashboardAnnouncementClose" aria-label="关闭公告"><i class="fa fa-times"></i></button>
            </div>
            <div id="dashboardAnnouncementContent" class="dashboard-announcement-modal-content"></div>
            <div class="dashboard-announcement-modal-footer">
                <button type="button" class="cb-btn cb-btn-alt-primary" id="dashboardAnnouncementConfirm">我知道了</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <nav class="center-entry-grid" aria-label="个人中心功能入口">
        <a class="center-entry-card quota" href="quota.php">
            <span class="center-entry-icon"><i class="fa fa-database"></i></span>
            <span class="center-entry-copy"><strong>资源配额</strong><small>空间、流量与使用情况</small></span>
            <i class="fa fa-angle-right"></i>
        </a>
        <a class="center-entry-card profile" href="profile.php">
            <span class="center-entry-icon"><i class="fa fa-user"></i></span>
            <span class="center-entry-copy"><strong>个人资料</strong><small>头像、昵称和联系方式</small></span>
            <i class="fa fa-angle-right"></i>
        </a>
        <a class="center-entry-card redeem" href="redeem.php">
            <span class="center-entry-icon"><i class="fa fa-ticket"></i></span>
            <span class="center-entry-copy"><strong>卡密兑换</strong><small>兑换空间与会员权益</small></span>
            <i class="fa fa-angle-right"></i>
        </a>
        <a class="center-entry-card security" href="security.php">
            <span class="center-entry-icon"><i class="fa fa-shield"></i></span>
            <span class="center-entry-copy"><strong>账号安全</strong><small>密码与账号绑定设置</small></span>
            <i class="fa fa-angle-right"></i>
        </a>
        <a class="center-entry-card wallet" href="wallet.php">
            <span class="center-entry-icon"><i class="fa fa-credit-card"></i></span>
            <span class="center-entry-copy"><strong>我的钱包</strong><small>文件收入、余额与提现</small></span>
            <i class="fa fa-angle-right"></i>
        </a>
        <a class="center-entry-card webdav" href="webdav.php">
            <span class="center-entry-icon"><i class="fa fa-folder-open"></i></span>
            <span class="center-entry-copy"><strong>WebDAV 同步</strong><small>设置连接凭据与同步目录</small></span>
            <i class="fa fa-angle-right"></i>
        </a>
    </nav>
    <?php endif; ?>

    <div class="center-detail-shell">
        <div class="section-card" id="center-quota-card">
            <div class="section-header">
                <i class="fa fa-hdd-o"></i>
                <h3>资源配额</h3>
            </div>
            <div class="section-body">
                <?php if($resource_info): ?>
                <div class="resource-grid">
                    <div class="resource-item">
                        <i class="fa fa-database"></i>
                        <span class="resource-text">
                            <span class="resource-label">已用存储</span>
                            <span class="value"><?php echo size_format($resource_info['storage_used']); ?></span>
                        </span>
                    </div>
                    <div class="resource-item">
                        <i class="fa fa-hdd-o"></i>
                        <span class="resource-text">
                            <span class="resource-label">可用存储</span>
                            <span class="value"><?php echo $resource_info['storage_unlimited'] ? '<span class="unlimited">无限制</span>' : size_format($resource_info['storage_remaining']); ?></span>
                        </span>
                    </div>
                    <div class="resource-item">
                        <i class="fa fa-exchange"></i>
                        <span class="resource-text">
                            <span class="resource-label">已用流量</span>
                            <span class="value"><?php echo size_format($resource_info['traffic_used']); ?></span>
                        </span>
                    </div>
                    <div class="resource-item">
                        <i class="fa fa-signal"></i>
                        <span class="resource-text">
                            <span class="resource-label">可用流量</span>
                            <span class="value"><?php echo $resource_info['traffic_unlimited'] ? '<span class="unlimited">无限制</span>' : size_format($resource_info['traffic_remaining']); ?></span>
                        </span>
                    </div>
                </div>
                <?php if(!$resource_info['storage_unlimited'] || !$resource_info['traffic_unlimited']): ?>
                <div class="progress-section">
                    <?php if(!$resource_info['storage_unlimited']): ?>
                    <div class="progress-item">
                        <div class="progress-label">
                            <span>存储使用率</span>
                            <span><?php echo round($resource_info['storage_percentage'], 2); ?>%</span>
                        </div>
                        <div class="progress-bar-custom">
                            <div class="bar bar-storage" style="width: <?php echo min(100, $resource_info['storage_percentage']); ?>%"></div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if(!$resource_info['traffic_unlimited']): ?>
                    <div class="progress-item">
                        <div class="progress-label">
                            <span>流量使用率</span>
                            <span><?php echo round($resource_info['traffic_percentage'], 2); ?>%</span>
                        </div>
                        <div class="progress-bar-custom">
                            <div class="bar bar-traffic" style="width: <?php echo min(100, $resource_info['traffic_percentage']); ?>%"></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php else: ?>
                <div class="alert-warning-box">
                    <i class="fa fa-exclamation-triangle"></i> 无法获取资源信息
                </div>
                <?php endif; ?>
                <div class="quota-shop-entry">
                    <a class="cb-btn cb-btn-alt-primary" href="shop.php"><i class="fa fa-shopping-bag cb-icon-muted"></i><span>前往配额商城</span></a>
                    <span>购买存储空间与流量套餐</span>
                </div>
            </div>
        </div>

        <div class="section-card" id="center-redeem-card">
            <div class="section-header">
                <i class="fa fa-gift"></i>
                <h3>卡密兑换</h3>
            </div>
            <div class="section-body">
                <form id="redeemForm" method="post">
                    <input type="hidden" name="action" value="redeem_card">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <div class="redeem-form">
                        <input type="text" name="card_code" placeholder="请输入卡密代码" required>
                        <button type="submit" class="cb-btn cb-btn-alt-primary">兑换</button>
                    </div>
                    <p class="redeem-hint"><i class="fa fa-info-circle"></i> 兑换成功后，存储空间和流量配额会立即增加</p>
                </form>
            </div>
        </div>

        <div class="section-card" id="center-profile-card">
            <div class="section-header">
                <i class="fa fa-user"></i>
                <h3>个人资料</h3>
            </div>
            <div class="section-body">
                <form id="profileForm" method="post">
                    <input type="hidden" name="action" value="update_profile">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <div class="form-grid">
                        <div class="form-card">
                            <label>用户名</label>
                            <input type="text" value="<?php echo htmlspecialchars($userrow['username']); ?>" readonly>
                        </div>
                        <div class="form-card">
                            <label>昵称</label>
                            <input type="text" name="nickname" value="<?php echo htmlspecialchars($userrow['nickname']); ?>" required>
                        </div>
                        <?php if($emailEnabled): ?>
                        <div class="form-card form-card-full">
                            <label>邮箱</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($userrow['email']); ?>" placeholder="用于找回密码" readonly>
                            <div class="help-text">请在“账号安全”中的“邮箱绑定”标签管理邮箱</div>
                        </div>
                        <?php endif; ?>
                        <div class="form-actions">
                            <button type="submit" class="cb-btn cb-btn-alt-primary btn-save"><i class="fa fa-check"></i><span>保存修改</span></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="section-card" id="center-security-card">
            <div class="section-header">
                <i class="fa fa-lock"></i>
                <h3>账号安全</h3>
            </div>
            <div class="section-body">
                <div class="security-tabs">
                    <button type="button" class="active" data-tab="pwd"><i class="fa fa-key"></i> 修改密码</button>
                    <button type="button" data-tab="social"><i class="fa fa-plug"></i> 账号绑定</button>
                    <?php if($emailEnabled): ?>
                    <button type="button" data-tab="email"><i class="fa fa-envelope"></i> 邮箱绑定</button>
                    <?php endif; ?>
                </div>

                <div class="security-tab-content active" id="pwd">
                    <form id="passwordForm" class="password-form" method="post">
                        <input type="hidden" name="action" value="change_password">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <div class="form-group">
                            <label>原密码</label>
                            <input type="password" name="old_password" placeholder="请输入当前密码" required>
                        </div>
                        <div class="form-group">
                            <label>新密码</label>
                            <input type="password" name="new_password" placeholder="新密码（至少6位）" required>
                        </div>
                        <div class="form-group">
                            <label>确认密码</label>
                            <input type="password" name="confirm_password" placeholder="再次输入新密码" required>
                        </div>
                        <button type="submit" class="cb-btn cb-btn-alt-primary btn-submit"><i class="fa fa-lock"></i><span>修改密码</span></button>
                    </form>
                </div>

                <div class="security-tab-content" id="social">
                    <div class="social-bind-list">
<?php if(!$conf['login_apiurl'] || !$conf['login_appid'] || !$conf['login_appkey']):?>
                        <div class="social-empty">
                            <i class="fa fa-info-circle"></i>
                            <span>管理员暂未开启快捷登录</span>
                        </div>
<?php else:?>
<?php if($conf['login_qq']):?>
                        <div class="social-item">
                            <div class="social-info">
                                <div class="social-icon qq"><i class="fa fa-qq"></i></div>
                                <div>
                                    <div class="social-name">QQ 账号</div>
                                    <div class="social-status"><?php echo $qq_bound ? '<span class="social-status-bound"><i class="fa fa-check-circle"></i> 已绑定</span>' : '未绑定'; ?></div>
                                </div>
                            </div>
                            <button type="button" class="cb-btn cb-btn-sm <?php echo $qq_bound ? 'cb-btn-alt-secondary' : 'cb-btn-alt-primary'; ?> social-btn" onclick="<?php echo $qq_bound ? "unbindSocial('qq')" : "bindSocial('qq')"; ?>">
                                <?php echo $qq_bound ? '解绑' : '绑定'; ?>
                            </button>
                        </div>
<?php endif;?>
<?php if($conf['login_wx']):?>
                        <div class="social-item">
                            <div class="social-info">
                                <div class="social-icon wx"><i class="fa fa-weixin"></i></div>
                                <div>
                                    <div class="social-name">微信账号</div>
                                    <div class="social-status"><?php echo $wx_bound ? '<span class="social-status-bound"><i class="fa fa-check-circle"></i> 已绑定</span>' : '未绑定'; ?></div>
                                </div>
                            </div>
                            <button type="button" class="cb-btn cb-btn-sm <?php echo $wx_bound ? 'cb-btn-alt-secondary' : 'cb-btn-alt-primary'; ?> social-btn" onclick="<?php echo $wx_bound ? "unbindSocial('wx')" : "bindSocial('wx')"; ?>">
                                <?php echo $wx_bound ? '解绑' : '绑定'; ?>
                            </button>
                        </div>
<?php endif;?>
<?php if(!$conf['login_qq'] && !$conf['login_wx']):?>
                        <div class="social-empty">
                            <i class="fa fa-info-circle"></i>
                            <span>管理员暂未开启任何快捷登录</span>
                        </div>
<?php endif;?>
<?php endif;?>
                    </div>
                </div>

                <?php if($emailEnabled): ?>
                <div class="security-tab-content" id="email">
                    <?php if($email_bound): ?>
                    <form id="unbindEmailForm" class="email-bind-form" method="post">
                        <input type="hidden" name="action" value="unbind_email">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <div class="current-email">
                            <div class="email-text"><i class="fa fa-envelope"></i> <?php echo htmlspecialchars($userrow['email']); ?></div>
                            <div class="email-hint">当前已绑定邮箱，解绑需要验证码校验</div>
                        </div>
                        <div class="form-group">
                            <label>确认解绑邮箱</label>
                            <div class="input-group">
                                <input type="email" id="unbindEmail" name="email" value="<?php echo htmlspecialchars($userrow['email']); ?>" placeholder="请输入当前绑定邮箱" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>验证码</label>
                            <div class="input-group">
                                <input type="text" name="code" class="code-input" placeholder="请输入验证码" required maxlength="6">
                                <button type="button" class="cb-btn cb-btn-alt-primary btn-send-code" id="btnSendUnbindCode" onclick="sendUnbindCode()">获取验证码</button>
                            </div>
                        </div>
                        <button type="submit" class="cb-btn cb-btn-alt-danger btn-submit">
                            <i class="fa fa-unlink"></i><span>确认解绑</span>
                        </button>
                    </form>
                    <?php else: ?>
                    <form id="bindEmailForm" class="email-bind-form" method="post">
                        <input type="hidden" name="action" value="bind_email">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <div class="form-group">
                            <label>绑定新邮箱</label>
                            <div class="input-group">
                                <input type="email" id="bindEmail" name="email" placeholder="请输入要绑定的邮箱" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>验证码</label>
                            <div class="input-group">
                                <input type="text" name="code" class="code-input" placeholder="请输入验证码" required maxlength="6">
                                <button type="button" class="cb-btn cb-btn-alt-primary btn-send-code" id="btnSendBindCode" onclick="sendBindCode()">获取验证码</button>
                            </div>
                        </div>
                        <button type="submit" class="cb-btn cb-btn-alt-primary btn-submit">
                            <i class="fa fa-link"></i><span>确认绑定</span>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://s4.zstatic.net/ajax/libs/layer/3.1.1/layer.min.js"></script>
<script src="<?php echo asset_url('js/user_center.js', '../assets/'); ?>"></script>
<?php if(!empty($announcements) && $center_view === 'dashboard'): ?>
<script src="<?php echo asset_url('js/user_dashboard_announcement.js', '../assets/'); ?>"></script>
<?php endif; ?>
<?php include SYSTEM_ROOT.'footer.php'; ?>
