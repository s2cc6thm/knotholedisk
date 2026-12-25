<?php ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-user"></i> 用户登录配置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">用户登录开关</label>
                            <select class="form-control" name="userlogin" default="<?php echo $conf['userlogin']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后用户可以使用账号密码登录</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">快捷登录开关</label>
                            <select class="form-control" name="quicklogin" id="quicklogin_select" default="<?php echo $conf['quicklogin']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后用户可以使用第三方快捷登录</span>
                        </div>
                    </div>

                    <div id="quicklogin_config" style="<?php echo $conf['quicklogin']==1?'':'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">聚合登录接口地址</label>
                                <input type="text" name="login_apiurl" value="<?php echo htmlspecialchars($conf['login_apiurl']); ?>" class="form-control" placeholder="https://example.com/"/>
                                <span class="help-text">接口地址要以http://或https://开头，以/结尾</span>
                            </div>
                        </div>

                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">应用APPID</label>
                                <input type="text" name="login_appid" value="<?php echo htmlspecialchars($conf['login_appid']); ?>" class="form-control" placeholder="从登录接口获取"/>
                            </div>
                            <div class="form-group">
                                <label class="form-label">应用APPKEY</label>
                                <input type="text" name="login_appkey" value="<?php echo htmlspecialchars($conf['login_appkey']); ?>" class="form-control" placeholder="从登录接口获取"/>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">开启的登录方式</label>
                                <div class="checkbox-group">
                                    <input type="hidden" name="login_qq" value="0"/>
                                    <input type="hidden" name="login_wx" value="0"/>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="login_qq" value="1" <?php echo $conf['login_qq']?'checked':null;?>>
                                        <span class="checkmark"><i class="fa fa-qq"></i> QQ登录</span>
                                    </label>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="login_wx" value="1" <?php echo $conf['login_wx']?'checked':null;?>>
                                        <span class="checkmark"><i class="fa fa-weixin"></i> 微信登录</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存设置
                        </button>
                    </div>
                </form>
            </div>
            <div class="card-footer info-footer">
                <i class="fa fa-info-circle"></i>
                <span>请勿随意更换快捷登录接口，以免导致用户无法登录。</span>
            </div>
        </div>

        