<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrf'] ?? '');
    $emailEnabled = !empty($data['emailEnabled']);
    $email = (string) ($data['email'] ?? '');
    $qqBound = !empty($data['qqBound']);
    $wxBound = !empty($data['wxBound']);
    $emailBound = !empty($data['emailBound']);
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $socialConfigured = !empty($conf['login_apiurl'])
        && !empty($conf['login_appid'])
        && !empty($conf['login_appkey']);
    $qqEnabled = !empty($conf['login_qq']);
    $wxEnabled = !empty($conf['login_wx']);
?>
<div class="section-card" id="center-security-card">
    <div class="section-header">
        <i class="fa fa-lock"></i>
        <h3>账号安全</h3>
    </div>
    <div class="section-body">
        <div class="security-tabs">
            <button type="button" class="active" data-tab="pwd"><i class="fa fa-key"></i> 修改密码</button>
            <button type="button" data-tab="social"><i class="fa fa-plug"></i> 账号绑定</button>
            <?php if ($emailEnabled): ?>
            <button type="button" data-tab="email"><i class="fa fa-envelope"></i> 邮箱绑定</button>
            <?php endif; ?>
        </div>
        <div class="security-tab-content active" id="pwd">
            <form id="passwordForm" class="password-form" method="post">
                <input type="hidden" name="action" value="change_password">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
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
                <?php if (!$socialConfigured): ?>
                <div class="social-empty">
                    <i class="fa fa-info-circle"></i>
                    <span>管理员暂未开启快捷登录</span>
                </div>
                <?php else: ?>
                    <?php if ($qqEnabled): ?>
                    <div class="social-item">
                        <div class="social-info">
                            <div class="social-icon qq"><i class="fa fa-qq"></i></div>
                            <div>
                                <div class="social-name">QQ 账号</div>
                                <div class="social-status"><?= $qqBound ? '<span class="social-status-bound"><i class="fa fa-check-circle"></i> 已绑定</span>' : '未绑定' ?></div>
                            </div>
                        </div>
                        <button type="button" class="cb-btn cb-btn-sm <?= $qqBound ? 'cb-btn-alt-secondary' : 'cb-btn-alt-primary' ?> social-btn" data-social-action="<?= $qqBound ? 'unbind' : 'bind' ?>" data-social-type="qq"><?= $qqBound ? '解绑' : '绑定' ?></button>
                    </div>
                    <?php endif; ?>
                    <?php if ($wxEnabled): ?>
                    <div class="social-item">
                        <div class="social-info">
                            <div class="social-icon wx"><i class="fa fa-weixin"></i></div>
                            <div>
                                <div class="social-name">微信账号</div>
                                <div class="social-status"><?= $wxBound ? '<span class="social-status-bound"><i class="fa fa-check-circle"></i> 已绑定</span>' : '未绑定' ?></div>
                            </div>
                        </div>
                        <button type="button" class="cb-btn cb-btn-sm <?= $wxBound ? 'cb-btn-alt-secondary' : 'cb-btn-alt-primary' ?> social-btn" data-social-action="<?= $wxBound ? 'unbind' : 'bind' ?>" data-social-type="wx"><?= $wxBound ? '解绑' : '绑定' ?></button>
                    </div>
                    <?php endif; ?>
                    <?php if (!$qqEnabled && !$wxEnabled): ?>
                    <div class="social-empty">
                        <i class="fa fa-info-circle"></i>
                        <span>管理员暂未开启任何快捷登录</span>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($emailEnabled): ?>
        <div class="security-tab-content" id="email">
            <?php if ($emailBound): ?>
            <form id="unbindEmailForm" class="email-bind-form" method="post">
                <input type="hidden" name="action" value="unbind_email">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <div class="current-email">
                    <div class="email-text"><i class="fa fa-envelope"></i> <?= View::e($email) ?></div>
                    <div class="email-hint">当前已绑定邮箱，解绑需要验证码校验</div>
                </div>
                <div class="form-group">
                    <label>确认解绑邮箱</label>
                    <div class="input-group">
                        <input type="email" id="unbindEmail" name="email" value="<?= View::e($email) ?>" placeholder="请输入当前绑定邮箱" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>验证码</label>
                    <div class="input-group">
                        <input type="text" name="code" class="code-input" placeholder="请输入验证码" required maxlength="6">
                        <button type="button" class="cb-btn cb-btn-alt-primary btn-send-code" id="btnSendUnbindCode">获取验证码</button>
                    </div>
                </div>
                <button type="submit" class="cb-btn cb-btn-alt-danger btn-submit">
                    <i class="fa fa-unlink"></i><span>确认解绑</span>
                </button>
            </form>
            <?php else: ?>
            <form id="bindEmailForm" class="email-bind-form" method="post">
                <input type="hidden" name="action" value="bind_email">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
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
                        <button type="button" class="cb-btn cb-btn-alt-primary btn-send-code" id="btnSendBindCode">获取验证码</button>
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
<?php
};
