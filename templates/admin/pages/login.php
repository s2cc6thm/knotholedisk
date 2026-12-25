<?php

declare(strict_types=1);

use RainbowDrive\Support\Asset;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $title = (string) ($data['title'] ?? '用户登录');
    $brandName = (string) ($data['brandName'] ?? '树洞网盘');
    $verifycode = (int) ($data['verifycode'] ?? 0);
    $verifyConfig = is_array($data['verifyConfig'] ?? null) ? $data['verifyConfig'] : ['enabled' => false, 'provider' => 'off'];
    $isHttps = !empty($data['isHttps']);
    $verifyPayload = json_encode($verifyConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="zh-CN" class="admin-login">
<head>
  <meta charset="UTF-8">
  <meta name="renderer" content="webkit">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>管理员登录 - <?= View::e($brandName) ?></title>
  <link href="<?= View::e(Asset::url('css/admin-login.css', '../assets/')) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/verify.css', '../assets/')) ?>" rel="stylesheet">
</head>
<body>
  <main class="ol-shell">
    <section class="ol-card">
      <div class="ol-brand">
        <div class="ol-mark">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>
        </div>
        <h1><?= View::e($brandName) ?></h1>
        <p>管理员登录</p>
      </div>
      <div class="ol-badges">
        <span class="ol-badge ol-badge--info">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>管理后台
        </span>
        <?php if ($verifycode === 1): ?>
        <span class="ol-badge ol-badge--warning">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>图形验证码
        </span>
        <?php endif; ?>
        <?php if ($isHttps): ?>
        <span class="ol-badge ol-badge--success">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><polyline points="9 12 11 14 15 10"/></svg>HTTPS 加密
        </span>
        <?php endif; ?>
      </div>
      <form method="post" id="adminLoginForm">
        <input type="hidden" name="verify_payload" id="adminVerifyPayload" value="">
        <input type="hidden" name="csrf_token" value="<?= View::e(Security::csrfToken()) ?>">
        <div class="ol-field">
          <label class="ol-sr-only" for="user">用户名</label>
          <input id="user" class="ol-input" type="text" name="user" placeholder="请输入管理员账号" autocomplete="username" required autofocus>
          <svg class="ol-field__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </div>
        <div class="ol-field ol-field--password">
          <label class="ol-sr-only" for="pass">密码</label>
          <input id="pass" class="ol-input" type="password" name="pass" placeholder="请输入登录密码" autocomplete="current-password" required>
          <svg class="ol-field__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          <button type="button" class="ol-eye" id="passToggle" aria-label="显示密码" aria-pressed="false">
            <svg class="ol-eye__on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg class="ol-eye__off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
          </button>
        </div>
        <?php if ($verifycode === 1): ?>
        <div class="ol-captcha">
          <div class="ol-field">
            <label class="ol-sr-only" for="code">验证码</label>
            <input id="code" class="ol-input" type="text" name="code" placeholder="请输入验证码" autocomplete="off" maxlength="8" required>
          </div>
          <img id="codeImg" class="ol-code" src="code.php?r=<?= time() ?>" alt="验证码图片，点击刷新" title="点击刷新验证码">
        </div>
        <?php endif; ?>
        <div class="ol-actions">
          <button type="reset" class="ol-btn ol-btn--ghost">清 空</button>
          <button type="submit" class="ol-btn ol-btn--primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>登 录
          </button>
        </div>
      </form>
      <div class="ol-divider">或</div>
      <a class="ol-home" href="../">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>返回站点首页
      </a>
    </section>
    <p class="ol-foot">&copy; <?= date('Y') ?> <?= View::e($brandName) ?> &middot; 仅限授权管理员访问</p>
  </main>
  <script type="application/json" data-global="CB_VERIFY"><?= $verifyPayload ?></script>
  <script src="<?= View::e(Asset::url('js/admin-pages/page-data.js', '../assets/')) ?>"></script>
  <script src="<?= View::e(Asset::url('js/verify/providers.js', '../assets/')) ?>"></script>
  <script src="<?= View::e(Asset::url('js/verify/widget.js', '../assets/')) ?>"></script>
  <script src="<?= View::e(Asset::url('js/admin-login.js', '../assets/')) ?>"></script>
</body>
</html>
<?php
};
