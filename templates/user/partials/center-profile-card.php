<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrf'] ?? '');
    $user = is_array($data['user'] ?? null) ? $data['user'] : [];
    $emailEnabled = !empty($data['emailEnabled']);
    $username = (string) ($user['username'] ?? '');
    $nickname = (string) ($user['nickname'] ?? '');
    $email = (string) ($user['email'] ?? '');
?>
<div class="section-card" id="center-profile-card">
    <div class="section-header">
        <i class="fa fa-user"></i>
        <h3>个人资料</h3>
    </div>
    <div class="section-body">
        <form id="profileForm" method="post">
            <input type="hidden" name="action" value="update_profile">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
            <div class="form-grid">
                <div class="form-card">
                    <label>用户名</label>
                    <input type="text" value="<?= View::e($username) ?>" readonly>
                </div>
                <div class="form-card">
                    <label>昵称</label>
                    <input type="text" name="nickname" value="<?= View::e($nickname) ?>" required>
                </div>
                <?php if ($emailEnabled): ?>
                <div class="form-card form-card-full">
                    <label>邮箱</label>
                    <input type="email" name="email" value="<?= View::e($email) ?>" placeholder="用于找回密码" readonly>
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
<?php
};
