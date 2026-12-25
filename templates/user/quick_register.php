<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $username = (string) ($data['username'] ?? '');
    $password = (string) ($data['password'] ?? '');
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
            <h1 class="auth-title">账户创建完成</h1>
            <p class="auth-subtitle auth-subtitle--compact">请保存系统为您生成的初始凭证</p>
            <div class="auth-result-box">
                <p><strong>登录账号：</strong><?= View::e($username) ?></p>
                <p><strong>初始密码：</strong><strong class="text-danger"><?= View::e($password) ?></strong></p>
            </div>
            <div class="auth-result-warn">
                <i class="fa fa-exclamation-triangle"></i> 请妥善保存账号与初始密码，关闭页面后系统不再重复显示。
            </div>
            <a href="login.php" class="auth-submit">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path></svg>
                <span>前往登录</span>
            </a>
        </div>
    </main>
</div>
<?php
};
