<?php
            if(isset($_POST['do']) && $_POST['do']=='submit'){
                if(!checkRefererHost())exit;
                include_once(ROOT."security_password.php");
                $user=$_POST['user'];
                $oldpwd=$_POST['oldpwd'];
                $newpwd=$_POST['newpwd'];
                $newpwd2=$_POST['newpwd2'];
                if($user==null)showmsg('用户名不能为空！',3);
                saveSetting('admin_user',$user);
                if(!empty($newpwd) && !empty($newpwd2)){
                    $stored_password = $conf['admin_pwd'];
                    $password_valid = false;
                    if (is_password_hash($stored_password)) {
                        $password_valid = password_verify_bcrypt($oldpwd, $stored_password);
                    } else {
                        $password_valid = ($oldpwd === $stored_password);
                    }
                    if(!$password_valid)showmsg('旧密码不正确！',3);
                    if($newpwd!=$newpwd2)showmsg('两次输入的密码不一致！',3);
                    $new_hash = password_hash_bcrypt($newpwd);
                    saveSetting('admin_pwd',$new_hash);
                }
                showmsg('修改成功！请重新登录',1);
            }
        ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-lock"></i> 管理员账号设置</h3>
            </div>
            <div class="card-body">
                <form action="./set.php?mod=account" method="post" class="settings-form">
                    <input type="hidden" name="do" value="submit"/>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">用户名</label>
                            <input type="text" name="user" value="<?php echo htmlspecialchars($conf['admin_user']); ?>" class="form-control" required placeholder="请输入管理员用户名"/>
                            <span class="help-text">登录后台管理系统的用户名</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">旧密码</label>
                            <input type="password" name="oldpwd" value="" class="form-control" placeholder="请输入当前的管理员密码"/>
                            <span class="help-text">修改密码时需要验证旧密码</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">新密码</label>
                            <input type="password" name="newpwd" value="" class="form-control" placeholder="不修改请留空"/>
                            <span class="help-text">设置新密码，至少6位字符</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">确认新密码</label>
                            <input type="password" name="newpwd2" value="" class="form-control" placeholder="不修改请留空"/>
                            <span class="help-text">再次输入新密码以确认</span>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存修改
                        </button>
                    </div>
                </form>
            </div>
            <div class="card-footer warning-footer">
                <i class="fa fa-exclamation-triangle"></i>
                <span>修改账号密码后需要重新登录，请牢记您的新密码！</span>
            </div>
        </div>
        