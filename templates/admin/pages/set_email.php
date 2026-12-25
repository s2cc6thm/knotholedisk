<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrf'] ?? '');
    $config = is_array($data['config'] ?? null) ? $data['config'] : [];
    $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
    $enabled = intval($config['is_enabled'] ?? 0) === 1;
    $secure = (string) ($config['smtp_secure'] ?? '');
?>
<div class="main-content">
    <div class="page-header">
        <h1 class="page-title"><i class="fa fa-envelope"></i> 邮箱配置</h1>
        <p class="page-desc">配置邮件发送服务，用于用户注册、找回密码等功能的邮箱验证</p>
    </div>
    <div class="content-grid">
        <div class="config-section">
            <div class="section-header">
                <h2><i class="fa fa-cog"></i> SMTP配置</h2>
            </div>
            <form id="emailConfigForm">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <div class="form-group">
                    <label>SMTP服务器</label>
                    <input type="text" class="form-control" name="smtp_server" value="<?= View::e($config['smtp_server'] ?? '') ?>" placeholder="smtp.qq.com">
                    <span class="help-text">QQ邮箱为 smtp.qq.com，163邮箱为 smtp.163.com</span>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>SMTP端口</label>
                        <input type="number" class="form-control" name="smtp_port" value="<?= intval($config['smtp_port'] ?? 0) ?>" placeholder="587">
                        <span class="help-text">TLS: 587, SSL: 465</span>
                    </div>
                    <div class="form-group">
                        <label>加密方式</label>
                        <select class="form-control" name="smtp_secure">
                            <option value="tls" <?= $secure === 'tls' ? 'selected' : '' ?>>TLS</option>
                            <option value="ssl" <?= $secure === 'ssl' ? 'selected' : '' ?>>SSL</option>
                            <option value="none" <?= $secure === 'none' ? 'selected' : '' ?>>无加密</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>SMTP用户名</label>
                    <input type="email" class="form-control" name="smtp_user" value="<?= View::e($config['smtp_user'] ?? '') ?>" placeholder="your-email@qq.com">
                    <span class="help-text">通常是完整的邮箱地址</span>
                </div>
                <div class="form-group">
                    <label>SMTP密码/授权码</label>
                    <input type="password" class="form-control" name="smtp_pass" value="<?= View::e($config['smtp_pass'] ?? '') ?>" placeholder="请输入SMTP密码或授权码">
                    <span class="help-text">QQ邮箱需要使用授权码，不是QQ密码</span>
                </div>
                <div class="form-group">
                    <label>发件人邮箱</label>
                    <input type="email" class="form-control" name="from_email" value="<?= View::e($config['from_email'] ?? '') ?>" placeholder="noreply@example.com">
                    <span class="help-text">实际发送邮件的邮箱地址</span>
                </div>
                <div class="form-group">
                    <label>发件人名称</label>
                    <input type="text" class="form-control" name="from_name" value="<?= View::e($config['from_name'] ?? '') ?>" placeholder="树洞网盘">
                    <span class="help-text">邮件中显示的发件人名称</span>
                </div>
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_enabled" value="1" <?= $enabled ? 'checked' : '' ?>>
                        <span>启用邮件功能</span>
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-save"><i class="fa fa-save"></i> 保存配置</button>
                </div>
            </form>
        </div>
        <div class="sidebar">
            <div class="status-card <?= $enabled ? 'enabled' : 'disabled' ?>">
                <div class="status-icon">
                    <i class="fa <?= $enabled ? 'fa-check-circle' : 'fa-times-circle' ?>"></i>
                </div>
                <div class="status-info">
                    <div class="status-title">邮件功能</div>
                    <div class="status-text"><?= $enabled ? '已启用' : '已禁用' ?></div>
                </div>
            </div>
            <div class="test-card">
                <div class="section-header">
                    <h3><i class="fa fa-paper-plane"></i> 测试发送</h3>
                </div>
                <form id="testForm">
                    <div class="form-group">
                        <input type="email" class="form-control" name="test_email" placeholder="输入测试邮箱地址">
                    </div>
                    <button type="submit" class="btn-test"><i class="fa fa-send"></i> 发送测试邮件</button>
                </form>
            </div>
            <div class="stats-card">
                <div class="section-header">
                    <h3><i class="fa fa-bar-chart"></i> 验证码统计</h3>
                </div>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-value"><?= intval($stats['total'] ?? 0) ?></div>
                        <div class="stat-label">总记录</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= intval($stats['used'] ?? 0) ?></div>
                        <div class="stat-label">已使用</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= intval($stats['unused'] ?? 0) ?></div>
                        <div class="stat-label">未使用</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= intval($stats['expired'] ?? 0) ?></div>
                        <div class="stat-label">已过期</div>
                    </div>
                </div>
                <div class="cleanup-form">
                    <select id="cleanupDays">
                        <option value="7">7天前</option>
                        <option value="30">30天前</option>
                        <option value="90">90天前</option>
                    </select>
                    <button type="button" onclick="cleanupCodes()"><i class="fa fa-trash"></i> 清理过期记录</button>
                </div>
            </div>
            <div class="guide-card">
                <div class="section-header">
                    <h3><i class="fa fa-question-circle"></i> 使用说明</h3>
                </div>
                <div class="guide-content">
                    <h4>QQ邮箱配置步骤：</h4>
                    <ol>
                        <li>登录QQ邮箱网页版</li>
                        <li>进入【设置】→【账户】</li>
                        <li>找到【POP3/IMAP/SMTP/Exchange/CardDAV/CalDAV服务】</li>
                        <li>开启 <strong>SMTP服务</strong></li>
                        <li>点击【生成授权码】</li>
                        <li>将授权码填入上方【SMTP密码/授权码】</li>
                    </ol>
                    <div class="warning-box">
                        <i class="fa fa-exclamation-triangle"></i>
                        <div>
                            <strong>注意事项：</strong><br>
                            • 授权码不是QQ密码<br>
                            • 授权码只能生成一次，请妥善保存<br>
                            • 如果更换邮箱需要重新配置
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
};
