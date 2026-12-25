<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrfToken'] ?? '');
    $verifyConfig = is_array($data['verifyConfig'] ?? null) ? $data['verifyConfig'] : [];
    $quickRaw = $data['quickRegister'] ?? null;
    $quickRegister = is_string($quickRaw) && in_array($quickRaw, ['qq', 'wx'], true) ? $quickRaw : null;
    $nav = is_array($data['nav'] ?? null) ? $data['nav'] : [];
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $brandIcon = (string) ($nav['brandIcon'] ?? '');
    $brandMain = (string) ($nav['brandMain'] ?? '');
    $brandAccent = (string) ($nav['brandAccent'] ?? '');
    $siteTitleRaw = (string) ($nav['siteTitleRaw'] ?? '');
    $siteHome = (string) ($nav['siteHome'] ?? '../');
    $qqEnabled = !empty($conf['login_qq']);
    $wxEnabled = !empty($conf['login_wx']);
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
            <h1 class="auth-title">用户访问认证</h1>
            <p class="auth-subtitle">请输入账号凭证...</p>
            <form id="loginForm" class="auth-form" method="post" novalidate>
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <div class="auth-field">
                    <input id="login-user" class="auth-input" type="text" name="username" autocomplete="username" placeholder=" " aria-label="登录账号" required>
                    <label class="auth-float-label" for="login-user">登录账号</label>
                </div>
                <div class="auth-field">
                    <input id="login-password" class="auth-input" type="password" name="password" autocomplete="current-password" placeholder=" " aria-label="登录密码" required>
                    <label class="auth-float-label" for="login-password">登录密码</label>
                </div>
                <button type="submit" class="auth-submit" id="loginSubmitBtn">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path>
                    </svg>
                    <span>验证身份</span>
                </button>
                <div class="auth-extra">
                    <label class="auth-check">
                        <input type="checkbox" name="remember">
                        <span>记住我（30 天）</span>
                    </label>
                    <a href="../">返回首页</a>
                </div>
            </form>
            <?php if ($qqEnabled || $wxEnabled): ?>
            <div class="auth-divider">快捷登录</div>
            <div class="auth-oauth">
                <?php if ($qqEnabled): ?>
                <a href="#" class="auth-oauth-btn is-qq" data-oauth-connect="qq"><i class="fa fa-qq"></i><span>QQ 登录</span></a>
                <?php endif; ?>
                <?php if ($wxEnabled): ?>
                <a href="#" class="auth-oauth-btn is-wx" data-oauth-connect="wx"><i class="fa fa-wechat"></i><span>微信登录</span></a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <p class="auth-hint">
                还没有账号？<a href="register.php">立即注册</a> &nbsp;&middot;&nbsp; <a href="../tour/index.php">游客中心</a>
            </p>
        </div>
    </main>
</div>
<script type="application/json" id="page-data"><?= json_encode([
    'verify' => $verifyConfig,
    'quickRegister' => $quickRegister,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php
};
