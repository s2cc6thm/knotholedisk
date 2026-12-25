<?php
            $verifyProviderValue = \lib\HumanVerify::provider();
            $messageRateLimitValue = (isset($conf['message_rate_limit']) && $conf['message_rate_limit'] !== '') ? intval($conf['message_rate_limit']) : 3;
        ?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-shield"></i> 人机验证设置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">验证平台</label>
                            <select class="form-control" name="verify_provider" default="<?php echo htmlspecialchars($verifyProviderValue); ?>">
                                <option value="off">关闭</option>
                                <option value="dingxiang">顶象验证码</option>
                                <option value="geetest">极验 GeeTest v4</option>
                                <option value="turnstile">Cloudflare Turnstile</option>
                            </select>
                            <span class="help-text">启用后将在用户登录、注册获取邮箱验证码、管理员登录及消息发送触发频率限制时进行人机验证</span>
                        </div>
                    </div>

                    <div data-verify-provider="dingxiang" style="<?php echo $verifyProviderValue === 'dingxiang' ? '' : 'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">顶象 App ID</label>
                                <input type="text" name="dingxiang_app_id" value="<?php echo htmlspecialchars($conf['dingxiang_app_id'] ?? ''); ?>" class="form-control" placeholder="请输入顶象 App ID" autocomplete="off" maxlength="128"/>
                                <span class="help-text">顶象控制台「无感验证 - 应用管理」中的 AppId</span>
                            </div>
                            <div class="form-group">
                                <label class="form-label">顶象 App Secret</label>
                                <input type="password" name="dingxiang_app_secret" value="<?php echo htmlspecialchars($conf['dingxiang_app_secret'] ?? ''); ?>" class="form-control" placeholder="请输入顶象 App Secret" autocomplete="new-password" maxlength="128"/>
                                <span class="help-text">仅保存在服务端，用于 tokenVerify 校验签名</span>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">顶象 API Server</label>
                                <input type="url" name="dingxiang_api_server" value="<?php echo htmlspecialchars($conf['dingxiang_api_server'] ?? ''); ?>" class="form-control" placeholder="https://cap.dingxiang-inc.com" autocomplete="off" maxlength="200"/>
                                <span class="help-text">控制台应用管理页面显示的 apiServer，留空默认使用 https://cap.dingxiang-inc.com</span>
                            </div>
                        </div>
                    </div>

                    <div data-verify-provider="geetest" style="<?php echo $verifyProviderValue === 'geetest' ? '' : 'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">极验 Captcha ID</label>
                                <input type="text" name="geetest_captcha_id" value="<?php echo htmlspecialchars($conf['geetest_captcha_id'] ?? ''); ?>" class="form-control" placeholder="请输入 GeeTest Captcha ID" autocomplete="off" maxlength="128"/>
                                <span class="help-text">极验后台行为验业务场景生成的 captcha_id</span>
                            </div>
                            <div class="form-group">
                                <label class="form-label">极验 Captcha Key</label>
                                <input type="password" name="geetest_captcha_key" value="<?php echo htmlspecialchars($conf['geetest_captcha_key'] ?? ''); ?>" class="form-control" placeholder="请输入 GeeTest Captcha Key" autocomplete="new-password" maxlength="128"/>
                                <span class="help-text">仅保存在服务端，用于计算 sign_token 并二次校验</span>
                            </div>
                        </div>
                    </div>

                    <div data-verify-provider="turnstile" style="<?php echo $verifyProviderValue === 'turnstile' ? '' : 'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">Turnstile Site Key</label>
                                <input type="text" name="turnstile_sitekey" value="<?php echo htmlspecialchars($conf['turnstile_sitekey'] ?? ''); ?>" class="form-control" placeholder="请输入 Turnstile Site Key" autocomplete="off" maxlength="128"/>
                                <span class="help-text">Cloudflare 控制台 Turnstile 站点公钥</span>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Turnstile Secret Key</label>
                                <input type="password" name="turnstile_secretkey" value="<?php echo htmlspecialchars($conf['turnstile_secretkey'] ?? ''); ?>" class="form-control" placeholder="请输入 Turnstile Secret Key" autocomplete="new-password" maxlength="128"/>
                                <span class="help-text">Cloudflare 控制台 Turnstile 站点密钥，仅保存在服务端</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">消息发送频率限制</label>
                            <div class="input-group">
                                <input type="number" name="message_rate_limit" value="<?php echo $messageRateLimitValue; ?>" class="form-control" min="0" max="1000" step="1" required/>
                                <span class="input-addon">条 / 分钟</span>
                            </div>
                            <span class="help-text">每个用户每分钟允许向管理员直接发送的消息数量，超出后需完成人机验证才能继续发送；0 表示不限制</span>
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
                <span>
                    顶象控制台：<a href="https://www.dingxiang-inc.com/" target="_blank" rel="noreferrer">点此进入</a> &nbsp;|&nbsp;
                    极验控制台：<a href="https://console.geetest.com/" target="_blank" rel="noreferrer">点此进入</a> &nbsp;|&nbsp;
                    Cloudflare 控制台：<a href="https://dash.cloudflare.com/" target="_blank" rel="noreferrer">点此进入</a>
                </span>
            </div>
        </div>

        