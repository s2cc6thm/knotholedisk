<?php
            $apiManifest = require SYSTEM_ROOT . 'api_manifest.php';
            $apiModuleEnabled = function ($code) use ($conf) {
                $key = 'api_module_' . $code;
                return !array_key_exists($key, $conf) || trim((string)$conf[$key]) === '' || (string)$conf[$key] === '1';
            };
            $apiRootUrl = marketplace_base_url();
        ?>

        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-code"></i> 系统 API 设置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">系统 API 总开关</label>
                            <select class="form-control" name="api_open" default="<?php echo htmlspecialchars((string)($conf['api_open'] ?? '0')); ?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">关闭后所有 API 请求统一返回错误码 -5，不影响网站网页功能；开启后还需模块开关放行对应模块。</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">浏览器来源域名白名单</label>
                            <input type="text" name="api_referer" value="<?php echo htmlspecialchars($conf['api_referer'] ?? ''); ?>" class="form-control" placeholder="example.com|example.org"/>
                            <span class="help-text">多个域名用 | 隔开，留空不限制。仅校验浏览器携带的 Origin/Referer，App 与服务端调用不受影响；同时作为跨域允许来源。</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">开放模块</label>
                            <div class="checkbox-group">
                                <?php foreach ($apiManifest['modules'] as $moduleCode => $moduleMeta): ?>
                                    <input type="hidden" name="api_module_<?php echo htmlspecialchars($moduleCode); ?>" value="0"/>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="api_module_<?php echo htmlspecialchars($moduleCode); ?>" value="1" <?php echo $apiModuleEnabled($moduleCode) ? 'checked' : ''; ?>>
                                        <span class="checkmark"><strong><?php echo htmlspecialchars($moduleMeta['title']); ?></strong> — <?php echo htmlspecialchars($moduleMeta['desc']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <span class="help-text">关闭某模块后，该模块下的全部接口返回错误码 -5。登录、注册接口属于“账号与认证”模块。</span>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存设置
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-book"></i> API 接入信息与文档</h3>
            </div>
            <div class="card-body">
                <div class="api-redirect-notice">
                    <div class="redirect-content">
                        <h4>统一 API 入口</h4>
                        <p>基础地址：<code><?php echo htmlspecialchars($apiRootUrl . 'api.php'); ?></code></p>
                        <p>认证方式：除登录、注册、发送注册邮箱验证码外，所有接口需在请求头携带 <code>Authorization: Bearer &lt;token&gt;</code>，Token 有效期为 30 天。</p>
                        <p>请求参数可使用 Query、表单、JSON 或 multipart/form-data；响应统一为 <code>{"code":0,"msg":"ok","data":{...}}</code>。</p>
                        <div class="redirect-link-box">
                            <a href="<?php echo htmlspecialchars($apiRootUrl . 'doc.php'); ?>" class="btn btn-primary redirect-btn" target="_blank" rel="noreferrer">
                                <i class="fa fa-external-link"></i> 打开系统 API 文档
                            </a>
                            <p class="redirect-hint">
                                <i class="fa fa-info-circle"></i>
                                接口文档与后台共用同一份接口清单，文档包含全部接口的参数、返回字段、错误码和支付处理说明。
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        