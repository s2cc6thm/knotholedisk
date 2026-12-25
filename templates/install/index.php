<?php

declare(strict_types=1);

use RainbowDrive\Install\Installer;
use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $isLocked = !empty($data['isLocked']);
    $step = (int) ($data['step'] ?? Installer::STEP_ENVIRONMENT);
    $isJump = !empty($data['isJump']);
    $errorMsg = (string) ($data['errorMsg'] ?? '');
    $sqlErrors = is_array($data['sqlErrors'] ?? null) ? $data['sqlErrors'] : [];
    $success = (int) ($data['success'] ?? 0);
    $lockStatus = !empty($data['lockStatus']);
    $hasExistingData = !empty($data['hasExistingData']);
    $mysqlVersion = (string) ($data['mysqlVersion'] ?? '');
    $formHost = (string) ($data['formHost'] ?? 'localhost');
    $formPort = (string) ($data['formPort'] ?? '3306');
    $formUser = (string) ($data['formUser'] ?? '');
    $formDatabase = (string) ($data['formDatabase'] ?? '');
    $dbconfig = is_array($data['dbconfig'] ?? null) ? $data['dbconfig'] : [];
    $envChecks = is_array($data['envChecks'] ?? null) ? $data['envChecks'] : [];
    $canInstall = !empty($data['canInstall']);
    $activeStepper = (int) ($data['activeStepper'] ?? $step);
    $backToStep2Url = (string) ($data['backToStep2Url'] ?? '?step=2');
    $csrfToken = (string) ($data['csrfToken'] ?? '');
    $assetPrefix = (string) ($data['assetPrefix'] ?? '../assets/');
    $siteHome = $isLocked ? '../' : './';
    $pageTitle = '树洞网盘 - 安装程序';
    $wizardSteps = [
        Installer::STEP_ENVIRONMENT => ['label' => '环境检测', 'desc' => '校验 PHP 版本与扩展'],
        Installer::STEP_DATABASE => ['label' => '数据库配置', 'desc' => '填写 MySQL 连接信息'],
        Installer::STEP_VERIFY => ['label' => '连接验证', 'desc' => '保存配置并准备建表'],
        Installer::STEP_INSTALL => ['label' => '安装完成', 'desc' => '初始化数据并锁定入口'],
    ];
    $cardMeta = [
        Installer::STEP_ENVIRONMENT => ['icon' => 'fa-sliders', 'title' => '运行环境检测', 'counter' => '步骤 1 / 4'],
        Installer::STEP_DATABASE => ['icon' => 'fa-database', 'title' => 'MySQL 数据库配置', 'counter' => '步骤 2 / 4'],
        Installer::STEP_VERIFY => ['icon' => 'fa-plug', 'title' => '保存与验证数据库', 'counter' => '步骤 3 / 4'],
        Installer::STEP_INSTALL => ['icon' => 'fa-exclamation-triangle', 'title' => '安装数据表', 'counter' => '步骤 3 / 4'],
        Installer::STEP_COMPLETE => ['icon' => 'fa-check-circle', 'title' => '安装已完成', 'counter' => '步骤 4 / 4'],
    ];
    $card = $cardMeta[$step] ?? $cardMeta[Installer::STEP_ENVIRONMENT];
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
  <script src="<?= View::e(Asset::url('js/install.js', $assetPrefix)) ?>"></script>
  <link href="<?= View::e(Asset::cdn('font_awesome_css')) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/tokens.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/layout.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/components.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/controls.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/dark.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/theme/responsive.css', $assetPrefix)) ?>" rel="stylesheet">
  <link href="<?= View::e(Asset::url('css/install.css', $assetPrefix)) ?>" rel="stylesheet">
</head>
<body class="is-install">
<div id="cb-page-container">
  <header id="cb-header">
    <div class="cb-header-inner">
      <div class="cb-header-left">
        <div class="cb-brand-group">
          <a class="cb-brand" href="<?= View::e($siteHome) ?>">
            <i class="fa fa-cloud cb-brand-icon" aria-hidden="true"></i>
            <span>树洞<span class="cb-brand-accent">网盘</span></span>
          </a>
        </div>
      </div>
      <div class="cb-header-actions">
        <span class="cb-install-header-tag"><?= $isLocked ? '已锁定' : '安装程序' ?></span>
        <button type="button" class="cb-btn cb-btn-alt-secondary cb-icon-btn" id="cbDarkToggle" aria-label="切换到深色模式" title="切换到深色模式">
          <i class="fa fa-moon-o cb-theme-icon cb-theme-icon-light" aria-hidden="true"></i>
          <i class="fa fa-sun-o cb-theme-icon cb-theme-icon-dark" aria-hidden="true"></i>
        </button>
      </div>
    </div>
  </header>
  <main id="cb-main">
    <div class="main-content">
      <section class="cb-hero-bubbles">
        <span class="cb-bubble cb-bubble-lg cb-bg-warning cb-bubble-pos-1"></span>
        <span class="cb-bubble cb-bg-success cb-bubble-pos-2"></span>
        <span class="cb-bubble cb-bubble-sm cb-bg-corporate cb-bubble-pos-3"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-earth cb-bubble-pos-4"></span>
        <span class="cb-bubble cb-bg-info cb-bubble-pos-5"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-6"></span>
        <?php if ($isLocked): ?>
        <div class="cb-install-stage cb-install-stage--centered">
          <div class="cb-install-card">
            <div class="cb-install-card-body">
              <div class="cb-result-hero">
                <div class="cb-feature-box">
                  <div class="cb-feature-box-inner is-sky">
                    <i class="fa fa-lock" aria-hidden="true"></i>
                  </div>
                </div>
                <h2>安装程序已锁定</h2>
                <p>系统已完成初始化安装。如需重新安装，请手动删除 <strong>install/install.lock</strong> 文件后再刷新当前页面。</p>
              </div>
              <div class="cb-install-actions cb-install-actions--center">
                <a class="cb-btn cb-btn-primary" href="../">
                  <i class="fa fa-home" aria-hidden="true"></i>
                  <span>进入网站首页</span>
                </a>
                <a class="cb-btn cb-btn-alt-primary" href="../admin/">
                  <i class="fa fa-cog" aria-hidden="true"></i>
                  <span>管理后台</span>
                </a>
              </div>
            </div>
          </div>
        </div>
        <?php else: ?>
        <form id="installActionForm" method="post" action="?step=<?= Installer::STEP_INSTALL ?>" hidden>
          <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
        </form>
        <div class="cb-install-stage">
          <div class="cb-install-grid">
            <aside class="cb-install-aside" aria-label="安装进度">
              <div class="cb-install-lead">
                <span class="cb-install-eyebrow"><i class="fa fa-cloud" aria-hidden="true"></i> 初始化部署</span>
                <h1>安装向导</h1>
                <p>按步骤校验运行环境并初始化 MySQL 数据表，完成后将自动生成安装锁。</p>
              </div>
              <ol class="cb-install-steps">
                <?php foreach ($wizardSteps as $index => $item):
                    $stepClass = '';
                    if ($index < $activeStepper || ($step === Installer::STEP_COMPLETE && $index === Installer::STEP_INSTALL)) {
                        $stepClass = 'is-done';
                    } elseif ($index === $activeStepper) {
                        $stepClass = 'is-active';
                    }
                ?>
                <li class="cb-install-step <?= View::e($stepClass) ?>"<?= $stepClass === 'is-active' ? ' aria-current="step"' : '' ?>>
                  <span class="cb-step-index" aria-hidden="true">
                    <?php if ($stepClass === 'is-done'): ?>
                    <i class="fa fa-check"></i>
                    <?php else: ?>
                    <?= (int) $index ?>
                    <?php endif; ?>
                  </span>
                  <span class="cb-step-text">
                    <span class="cb-step-label"><?= View::e($item['label']) ?></span>
                    <span class="cb-step-desc"><?= View::e($item['desc']) ?></span>
                  </span>
                </li>
                <?php endforeach; ?>
              </ol>
            </aside>
            <section class="cb-install-card" aria-label="安装操作区">
              <div class="cb-install-card-head">
                <h2 class="cb-install-card-title">
                  <i class="fa <?= View::e($card['icon']) ?>" aria-hidden="true"></i>
                  <span><?= View::e($card['title']) ?></span>
                </h2>
                <span class="cb-install-step-counter"><?= View::e($card['counter']) ?></span>
              </div>
              <div class="cb-install-card-body">
                <?php View::render('install/steps', $data); ?>
              </div>
            </section>
          </div>
        </div>
        <?php endif; ?>
      </section>
    </div>
  </main>
  <footer id="cb-footer">
    <div class="cb-footer-inner">
      <div>&copy; <?= date('Y') ?> <a href="<?= View::e($siteHome) ?>">树洞网盘</a></div>
      <div class="cb-footer-right">
        <span>安装向导</span>
      </div>
    </div>
  </footer>
</div>
</body>
</html>
<?php
};
