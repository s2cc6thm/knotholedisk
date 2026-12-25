<?php

declare(strict_types=1);

use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $basePath = (string) ($data['basePath'] ?? '/');
    $siteTitleRaw = (string) ($data['siteTitleRaw'] ?? '');
    $brandMain = (string) ($data['brandMain'] ?? '');
    $brandAccent = (string) ($data['brandAccent'] ?? '');
    $brandIcon = (string) ($data['brandIcon'] ?? 'fa-cloud');
    $boxClass = (string) ($data['boxClass'] ?? 'is-sky');
    $badgeClass = (string) ($data['badgeClass'] ?? '');
    $icon = (string) ($data['icon'] ?? 'fa-info-circle');
    $badge = (string) ($data['badge'] ?? '');
    $title = (string) ($data['title'] ?? '');
    $message = (string) ($data['message'] ?? '');
    $richHtml = (string) ($data['richHtml'] ?? '');
    $tips = is_array($data['tips'] ?? null) ? $data['tips'] : [];
    $actions = is_array($data['actions'] ?? null) ? $data['actions'] : [];
    $compact = !empty($data['compact']);
    $redirect = (string) ($data['redirect'] ?? '');
    $redirectDelay = max(0, (int) ($data['redirectDelay'] ?? 3));
    $bodyClass = (string) ($data['bodyClass'] ?? '');
    $pageTitle = (string) ($data['pageTitle'] ?? $title);
    $assetPrefix = $basePath . 'assets/';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="renderer" content="webkit">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="format-detection" content="telephone=no">
  <title><?= View::e($pageTitle) ?></title>
  <?php if ($redirect !== ''): ?>
  <meta http-equiv="refresh" content="<?= $redirectDelay ?>;url=<?= View::e($redirect) ?>">
  <?php endif; ?>
  <script src="<?= View::e(Asset::url('js/theme-init.js', $assetPrefix)) ?>"></script>
  <link href="<?= View::e(Asset::cdn('font_awesome_css')) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/tokens.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/layout.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/components.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/controls.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/dark.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/responsive.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/status-page.css', $assetPrefix)) ?>" rel="stylesheet">
</head>
<body class="<?= View::e($bodyClass) ?>">
<div id="cb-page-container">
  <?php if (!$compact): ?>
  <header id="cb-header">
    <div class="cb-header-inner">
      <div class="cb-header-left">
        <div class="cb-brand-group">
          <a class="cb-brand" href="<?= View::e($basePath) ?>">
            <i class="fa <?= View::e($brandIcon) ?> cb-brand-icon" aria-hidden="true"></i>
            <span><?= View::e($brandMain) ?><?php if ($brandAccent !== ''): ?><span class="cb-brand-accent"><?= View::e($brandAccent) ?></span><?php endif; ?></span>
          </a>
        </div>
      </div>
      <div class="cb-header-actions">
        <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn" id="cbDarkToggle" aria-label="切换到深色模式" title="切换到深色模式">
          <i class="fa fa-moon-o cb-theme-icon cb-theme-icon-light" aria-hidden="true"></i>
          <i class="fa fa-sun-o cb-theme-icon cb-theme-icon-dark" aria-hidden="true"></i>
        </button>
      </div>
    </div>
  </header>
  <?php endif; ?>

  <main id="cb-main">
    <div class="main-content">
      <section class="cb-hero-bubbles">
        <span class="cb-bubble cb-bubble-lg cb-bg-warning cb-bubble-pos-1"></span>
        <span class="cb-bubble cb-bg-success cb-bubble-pos-2"></span>
        <span class="cb-bubble cb-bubble-sm cb-bg-corporate cb-bubble-pos-3"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-pulse cb-bubble-pos-4"></span>
        <span class="cb-bubble cb-bg-info cb-bubble-pos-5"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-earth cb-bubble-pos-6"></span>

        <div class="cb-status-stage">
          <div class="cb-status-card" role="status">
            <div class="cb-feature-box">
              <div class="cb-feature-box-inner <?= View::e($boxClass) ?>">
                <i class="fa <?= View::e($icon) ?>" aria-hidden="true"></i>
              </div>
            </div>

            <?php if ($badge !== ''): ?>
            <span class="cb-status-code <?= View::e($badgeClass) ?>"><?= View::e($badge) ?></span>
            <?php endif; ?>

            <h1 class="cb-status-title"><?= View::e($title) ?></h1>

            <?php if ($message !== ''): ?>
            <p class="cb-status-message"><?= View::e($message) ?></p>
            <?php endif; ?>

            <?php if ($redirect !== ''): ?>
            <p class="cb-status-message">页面将在 <?= $redirectDelay ?> 秒后自动跳转，若未自动跳转请点击下方按钮。</p>
            <?php endif; ?>

            <?php if ($richHtml !== ''): ?>
            <div class="cb-status-rich"><?= $richHtml ?></div>
            <?php endif; ?>

            <?php if ($tips !== []): ?>
            <ul class="cb-status-tips">
              <?php foreach ($tips as $tip): ?>
              <li>
                <i class="fa fa-angle-right" aria-hidden="true"></i>
                <span><?= View::e($tip) ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if ($actions !== []): ?>
            <div class="cb-status-actions">
              <?php foreach ($actions as $action): ?>
              <a class="<?= View::e($action['class'] ?? '') ?>" href="<?= View::e($action['href'] ?? $basePath) ?>">
                <?php if (($action['icon'] ?? '') !== ''): ?><i class="fa <?= View::e($action['icon'] ?? '') ?>" aria-hidden="true"></i><?php endif; ?>
                <span><?= View::e($action['label'] ?? '返回') ?></span>
              </a>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </section>
    </div>
  </main>

  <?php if (!$compact): ?>
  <footer id="cb-footer">
    <div class="cb-footer-inner">
      <div>&copy; <?= date('Y') ?> <a href="<?= View::e($basePath) ?>"><?= View::e($siteTitleRaw) ?></a></div>
      <div class="cb-footer-right">
        <span>状态提示</span>
      </div>
    </div>
  </footer>
  <?php endif; ?>
</div>
<?php if (!$compact): ?>
<script src="<?= View::e(Asset::url('js/footer.js', $assetPrefix)) ?>"></script>
<?php endif; ?>
</body>
</html>
<?php
};
