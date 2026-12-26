<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrfToken'] ?? '');
    $emailEnabled = !empty($data['emailEnabled']);
    $verifyConfig = is_array($data['verifyConfig'] ?? null) ? $data['verifyConfig'] : [];
    $nav = is_array($data['nav'] ?? null) ? $data['nav'] : [];
    $brandIcon = (string) ($nav['brandIcon'] ?? '');
    $brandMain = (string) ($nav['brandMain'] ?? '');
    $brandAccent = (string) ($nav['brandAccent'] ?? '');
    $siteTitleRaw = (string) ($nav['siteTitleRaw'] ?? '');
    $siteHome = (string) ($nav['siteHome'] ?? '../');
?>
<div class="auth-page">
    <aside class="auth-visual">
        <div class="auth-visual-bottom">
            <p class="auth-slogan">Data Driven, Intelligent Future.</p>
            <p class="auth-meta"><?= View::e($siteTitleRaw) ?> | Copyright &copy; <?= date('Y') ?></p>
        </div>
    </aside>
    <main class="auth-main">
        <div class="auth-panel">
            <a class="auth-brand-row" href="<?= View::e($siteHome) ?>">
                <?php if ($brandIcon !== ''): ?><span class="auth-brand-icon"><i class="fa <?= View::e($brandIcon) ?>"></i></span><?php endif; ?>
                <span class="auth-brand-name"><?= View::e($brandMain) ?><?php if ($brandAccent !== ''): ?><span><?= View::e($brandAccent) ?></span><?php endif; ?></span>
            </a>
            <h1 class="auth-title">创建新账户</h1>
            <p class="auth-subtitle auth-subtitle--compact">填写账户信息开通云端空间...</p>
            <form id="registerForm" class="auth-form auth-form--compact" method="post" novalidate>
                <div class="auth-field">
                    <input id="reg-username" class="auth-input" type="text" name="username" autocomplete="username" placeholder=" " aria-label="用户名" required maxlength="20">
                    <label class="auth-float-label" for="reg-username">用户名（4-20位字母数字）</label>
                </div>
                <div id="usernameHint" class="auth-field-note">登录账号注册后不可修改</div>
                <div class="auth-field">
                    <input id="reg-password" class="auth-input" type="password" name="password" autocomplete="new-password" placeholder=" " aria-label="登录密码" required>
                    <label class="auth-float-label" for="reg-password">登录密码（至少 6 位）</label>
                </div>
                <div class="auth-field">
                    <input id="reg-password2" class="auth-input" type="password" name="confirm_password" autocomplete="new-password" placeholder=" " aria-label="确认密码" required>
                    <label class="auth-float-label" for="reg-password2">再次确认密码</label>
                </div>
                <?php if ($emailEnabled): ?>
                <div class="auth-field">
                    <input id="reg-email" class="auth-input" type="email" name="email" autocomplete="email" placeholder=" " aria-label="邮箱地址" required>
                    <label class="auth-float-label" for="reg-email">绑定邮箱地址</label>
                </div>
                <div class="auth-code-row">
                    <div class="auth-field">
                        <input id="reg-code" class="auth-input" type="text" name="email_code" placeholder=" " aria-label="邮箱验证码" maxlength="6" required>
                        <label class="auth-float-label" for="reg-code">6 位邮箱验证码</label>
                    </div>
                    <button type="button" class="auth-code-btn" id="btnSendCode">获取验证码</button>
                </div>
                <?php else: ?>
                <input type="hidden" name="email" value="">
                <input type="hidden" name="email_code" value="">
                <?php endif; ?>
                <div class="auth-field">
                    <input id="reg-nickname" class="auth-input" type="text" name="nickname" placeholder=" " aria-label="昵称（可选）" maxlength="20">
                    <label class="auth-float-label" for="reg-nickname">昵称（可选，留空同用户名）</label>
                </div>
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <button type="submit" class="auth-submit">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path>
                    </svg>
                    <span>创建账户</span>
                </button>
            </form>
            <p class="auth-hint">
                已有账号？<a href="./login.php">返回登录</a> &nbsp;&middot;&nbsp; <a href="../">返回首页</a>
            </p>
        </div>
    </main>
</div>
<script type="application/json" id="page-data"><?= json_encode([
    'verify' => $verifyConfig,
    'emailEnabled' => $emailEnabled,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php
};
