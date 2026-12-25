<?php

include("../includes/common.php");
$title='用户管理';
include './head.php';

if($islogin==1){
}else exit("<script language='javascript'>window.location.href='./login.php';</script>");

$action = isset($_GET['action']) ? $_GET['action'] : 'add';
$uid = isset($_GET['uid']) ? intval($_GET['uid']) : 0;


$user = null;
if($action == 'edit' && $uid > 0){
    $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $uid]);
    if(!$user){
        exit("<script language='javascript'>alert('用户不存在');history.go(-1);</script>");
    }
}


$userEditCsrf = csrf_token();
if($_SERVER['REQUEST_METHOD'] == 'POST'){
    if(!checkRefererHost() || !isset($_POST['csrf_token']) || !hash_equals($userEditCsrf, (string)$_POST['csrf_token'])){
        exit("<script language='javascript'>alert('请求已失效，请刷新页面后重试');history.go(-1);</script>");
    }
    $username = trim((string)($_POST['username'] ?? ''));
    $nickname = trim((string)($_POST['nickname'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $email = trim((string)($_POST['email'] ?? ''));
    $level = intval($_POST['level'] ?? 0);
    $u_storage_quota_mb = max(0, floatval($_POST['u_storage_quota'] ?? 0));
    $u_traffic_quota_mb = max(0, floatval($_POST['u_traffic_quota'] ?? 0));
    $u_storage_quota = intval(round($u_storage_quota_mb * 1048576));
    $u_traffic_quota = intval(round($u_traffic_quota_mb * 1048576));
    $enable = isset($_POST['enable']) ? 1 : 0;

    if(empty($username)){
        exit("<script language='javascript'>alert('用户名不能为空');history.go(-1);</script>");
    }

    if($action == 'add'){
        $exists = $DB->getRow("SELECT uid FROM pre_user WHERE username=:username LIMIT 1", [':username' => $username]);
        if($exists){
            exit("<script language='javascript'>alert('用户名已存在');history.go(-1);</script>");
        }

        if(empty($password)){
            exit("<script language='javascript'>alert('密码不能为空');history.go(-1);</script>");
        }

        $pwd = password_hash($password, PASSWORD_DEFAULT);
        $addtime = date("Y-m-d H:i:s");
        $lasttime = date("Y-m-d H:i:s");
        $regip = real_ip();

        $sql = "INSERT INTO pre_user (username, nickname, password, email, level, u_storage_quota, u_traffic_quota, last_traffic_reset_time, enable, addtime, lasttime, regip) VALUES (:username, :nickname, :pwd, :email, :level, :storage_quota, :traffic_quota, NOW(), :enable, :addtime, :lasttime, :regip)";
        $ok = $DB->exec($sql, [
            ':username' => $username,
            ':nickname' => $nickname,
            ':pwd' => $pwd,
            ':email' => $email,
            ':level' => $level,
            ':storage_quota' => $u_storage_quota,
            ':traffic_quota' => $u_traffic_quota,
            ':enable' => $enable,
            ':addtime' => $addtime,
            ':lasttime' => $lasttime,
            ':regip' => $regip
        ]);

        if($ok){
            exit("<script language='javascript'>alert('添加用户成功');window.location.href='./user.php';</script>");
        }else{
            exit("<script language='javascript'>alert('添加用户失败');history.go(-1);</script>");
        }
    }else{
        $params = [
            ':nickname' => $nickname,
            ':email' => $email,
            ':level' => $level,
            ':storage_quota' => $u_storage_quota,
            ':traffic_quota' => $u_traffic_quota,
            ':enable' => $enable,
            ':uid' => $uid
        ];
        $sql = "UPDATE pre_user SET nickname=:nickname, email=:email, level=:level, u_storage_quota=:storage_quota, u_traffic_quota=:traffic_quota, enable=:enable";
        if ($enable === 1) {
            $sql .= ", ban_until=NULL";
        }

        if(!empty($password)){
            $params[':pwd'] = password_hash($password, PASSWORD_DEFAULT);
            $sql .= ", password=:pwd";
        }

        $sql .= " WHERE uid=:uid";

        if($DB->exec($sql, $params) !== false){
            exit("<script language='javascript'>alert('修改用户成功');window.location.href='./user.php';</script>");
        }else{
            exit("<script language='javascript'>alert('修改用户失败');window.location.href='./user.php';</script>");
        }
    }
}


function formatBytesToMB($bytes){
    if($bytes <= 0) return 0;
    return round($bytes / 1048576, 2);
}
?>
<div class="container">
    
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon">
                <i class="fa <?php echo $action=='add'?'fa-user-plus':'fa-pencil'; ?>"></i>
            </div>
            <h1><?php echo $action=='add'?'添加用户':'编辑用户'; ?></h1>
        </div>
        <div class="page-actions">
            <a href="./user.php" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> 返回列表</a>
        </div>
    </div>

    
    <div class="form-section">
        <form method="post" action="" class="edit-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($userEditCsrf); ?>">
            <div class="form-grid">
                
                <div class="form-card">
                    <div class="form-card-header">
                        <i class="fa fa-user"></i>
                        <span>基本信息</span>
                    </div>
                    <div class="form-card-body">
                        <div class="form-group">
                            <label for="username">用户名 <span class="required">*</span></label>
                            <input type="text" class="form-control" id="username" name="username" 
                                   value="<?php echo $user?$user['username']:''; ?>" 
                                   <?php echo $action=='edit'?'readonly':''; ?> required>
                            <?php if($action=='edit'): ?>
                            <small class="form-text text-muted">用户名不可修改</small>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group">
                            <label for="nickname">昵称</label>
                            <input type="text" class="form-control" id="nickname" name="nickname" 
                                   value="<?php echo $user?htmlspecialchars($user['nickname']):''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="email">邮箱</label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?php echo $user?htmlspecialchars($user['email']):''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="password">密码 <?php echo $action=='add'?'<span class="required">*</span>':'<small>(不填则不修改)</small>'; ?></label>
                            <input type="password" class="form-control" id="password" name="password" 
                                   <?php echo $action=='add'?'required':''; ?>>
                        </div>
                        
                        <div class="form-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="enable" value="1" 
                                       <?php echo ($user && $user['enable']==1) || !$user?'checked':''; ?>>
                                <span>账号状态正常</span>
                            </label>
                        </div>
                    </div>
                </div>

                
                <div class="form-card">
                    <div class="form-card-header">
                        <i class="fa fa-database"></i>
                        <span>配额设置</span>
                    </div>
                    <div class="form-card-body">
                        <div class="form-group">
                            <label for="level">用户等级</label>
                            <input type="number" class="form-control" id="level" name="level" 
                                   value="<?php echo $user?$user['level']:'0'; ?>" min="0">
                            <small class="form-text text-muted">0 为普通用户</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="u_storage_quota">额外存储配额 (MB)</label>
                            <input type="number" class="form-control" id="u_storage_quota" name="u_storage_quota" 
                                   value="<?php echo $user?formatBytesToMB($user['u_storage_quota']):'0'; ?>" min="0" step="0.01">
                        </div>
                        
                        <div class="form-group">
                            <label for="u_traffic_quota">额外流量配额 (MB)</label>
                            <input type="number" class="form-control" id="u_traffic_quota" name="u_traffic_quota" 
                                   value="<?php echo $user?formatBytesToMB($user['u_traffic_quota']):'0'; ?>" min="0" step="0.01">
                        </div>
                    </div>
                </div>
            </div>

            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="fa fa-save"></i> <?php echo $action=='add'?'添加用户':'保存修改'; ?>
                </button>
                <a href="./user.php" class="btn btn-secondary">
                    <i class="fa fa-times"></i> 取消
                </a>
            </div>
        </form>
    </div>
</div>

<link rel="stylesheet" href="../assets/css/admin-user-edit.css?v=1">

</body>
</html>
