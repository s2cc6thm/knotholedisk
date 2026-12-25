<?php

if (!function_exists('status_page_escape')) {
    function status_page_escape($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('status_page_base_path')) {
    function status_page_base_path() {
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        if (preg_match('#^(.*?\.php)(?:/|$)#i', $script, $match)) {
            $script = $match[1];
        }
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        foreach (['/admin', '/user', '/pay', '/tour', '/install'] as $sub) {
            if (strlen($dir) >= strlen($sub) && substr($dir, -strlen($sub)) === $sub) {
                $dir = substr($dir, 0, -strlen($sub));
                break;
            }
        }
        return ($dir === '' || $dir === '.') ? '/' : $dir . '/';
    }
}

if (!function_exists('status_page_asset')) {
    function status_page_asset($path) {
        $clean = ltrim((string)$path, '/');
        $file = dirname(__DIR__) . '/assets/' . $clean;
        $version = is_file($file) ? (string)filemtime($file) : '1';
        return status_page_base_path() . 'assets/' . $clean . '?v=' . rawurlencode($version);
    }
}

if (!function_exists('render_status_page')) {
    function render_status_page($options = []) {
        $httpCode = isset($options['code']) ? (int)$options['code'] : 200;
        if ($httpCode >= 100 && $httpCode < 600 && !headers_sent()) {
            http_response_code($httpCode);
        }
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
        }

        $basePath = status_page_base_path();
        $siteTitleRaw = isset($options['site_title']) && $options['site_title'] !== ''
            ? (string)$options['site_title']
            : (string)($GLOBALS['conf']['title'] ?? '树洞网盘');
        $titleLen = function_exists('mb_strlen') ? mb_strlen($siteTitleRaw, 'UTF-8') : strlen($siteTitleRaw);
        if ($titleLen > 2 && function_exists('mb_substr')) {
            $brandMain = mb_substr($siteTitleRaw, 0, $titleLen - 2, 'UTF-8');
            $brandAccent = mb_substr($siteTitleRaw, -2, null, 'UTF-8');
        } else {
            $brandMain = $siteTitleRaw;
            $brandAccent = '';
        }

        $tone = isset($options['tone']) ? (string)$options['tone'] : 'primary';
        $boxClassMap = [
            'primary' => 'is-sky',
            'info' => 'is-sky',
            'danger' => 'is-pulse',
            'warning' => 'is-warning',
            'success' => 'is-earth',
            'purple' => 'is-elegance',
        ];
        $boxClass = $boxClassMap[$tone] ?? 'is-sky';

        $badgeToneMap = [
            'danger' => 'is-danger',
            'warning' => 'is-warning',
            'primary' => 'is-primary',
            'info' => 'is-primary',
        ];
        $badgeClass = $badgeToneMap[$tone] ?? '';

        $icon = isset($options['icon']) && $options['icon'] !== '' ? (string)$options['icon'] : 'fa-info-circle';
        $badge = isset($options['badge']) ? trim((string)$options['badge']) : '';
        $title = isset($options['title']) && $options['title'] !== '' ? (string)$options['title'] : '页面提示';
        $message = isset($options['message']) ? (string)$options['message'] : '';
        $html = isset($options['html']) ? (string)$options['html'] : '';
        $tips = isset($options['tips']) && is_array($options['tips']) ? $options['tips'] : [];
        $compact = !empty($options['compact']);
        $brandIcon = trim((string)($GLOBALS['conf']['site_icon'] ?? 'fa-cloud'));
        if ($brandIcon === '') {
            $brandIcon = 'fa-cloud';
        }

        if (isset($options['actions']) && is_array($options['actions'])) {
            $actions = $options['actions'];
        } else {
            $actions = [
                [
                    'label' => '返回上一页',
                    'href' => 'javascript:history.back()',
                    'icon' => 'fa-arrow-left',
                    'variant' => 'secondary',
                ],
                [
                    'label' => '返回首页',
                    'href' => $basePath,
                    'icon' => 'fa-home',
                    'variant' => 'primary',
                ],
            ];
        }

        $bodyClass = $compact ? 'is-status is-status-compact' : 'is-status';
        $pageTitle = $title . ' - ' . $siteTitleRaw;
        ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="renderer" content="webkit">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="format-detection" content="telephone=no">
  <title><?php echo status_page_escape($pageTitle); ?></title>
  <script>
  (function() {
    try {
      if (localStorage.getItem('cb_dark_mode') === '1') {
        document.documentElement.classList.add('cb-dark');
      }
    } catch (e) {}
  })();
  </script>
  <link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet">
  <link href="<?php echo status_page_escape(status_page_asset('css/codebase-theme.css')); ?>" rel="stylesheet">
  <link href="<?php echo status_page_escape(status_page_asset('css/status-page.css')); ?>" rel="stylesheet">
</head>
<body class="<?php echo $bodyClass; ?>">
<div id="cb-page-container">
  <?php if (!$compact): ?>
  <header id="cb-header">
    <div class="cb-header-inner">
      <div class="cb-header-left">
        <div class="cb-brand-group">
          <a class="cb-brand" href="<?php echo status_page_escape($basePath); ?>">
            <i class="fa <?php echo status_page_escape($brandIcon); ?> cb-brand-icon" aria-hidden="true"></i>
            <span><?php echo status_page_escape($brandMain); ?><?php if ($brandAccent !== ''): ?><span class="cb-brand-accent"><?php echo status_page_escape($brandAccent); ?></span><?php endif; ?></span>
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
        <span class="cb-bubble cb-bubble-lg cb-bg-warning" style="top: 16%; left: 10%;"></span>
        <span class="cb-bubble cb-bg-success" style="top: 18%; left: 82%;"></span>
        <span class="cb-bubble cb-bubble-sm cb-bg-corporate" style="top: 44%; left: 20%;"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-pulse" style="top: 34%; left: 88%;"></span>
        <span class="cb-bubble cb-bg-info" style="top: 70%; left: 76%;"></span>
        <span class="cb-bubble cb-bubble-lg cb-bg-earth" style="top: 76%; left: 14%;"></span>

        <div class="cb-status-stage">
          <div class="cb-status-card" role="status">
            <div class="cb-feature-box">
              <div class="cb-feature-box-inner <?php echo $boxClass; ?>">
                <i class="fa <?php echo status_page_escape($icon); ?>" aria-hidden="true"></i>
              </div>
            </div>

            <?php if ($badge !== ''): ?>
            <span class="cb-status-code <?php echo $badgeClass; ?>"><?php echo status_page_escape($badge); ?></span>
            <?php endif; ?>

            <h1 class="cb-status-title"><?php echo status_page_escape($title); ?></h1>

            <?php if ($message !== ''): ?>
            <p class="cb-status-message"><?php echo status_page_escape($message); ?></p>
            <?php endif; ?>

            <?php if ($html !== ''): ?>
            <div class="cb-status-rich"><?php echo $html; ?></div>
            <?php endif; ?>

            <?php if (!empty($tips)): ?>
            <ul class="cb-status-tips">
              <?php foreach ($tips as $tip): ?>
              <li>
                <i class="fa fa-angle-right" aria-hidden="true"></i>
                <span><?php echo status_page_escape($tip); ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if (!empty($actions)): ?>
            <div class="cb-status-actions">
              <?php foreach ($actions as $action):
                  $variant = $action['variant'] ?? 'secondary';
                  $btnClass = 'cb-btn cb-btn-alt-secondary';
                  if ($variant === 'primary') {
                      $btnClass = 'cb-btn cb-btn-primary';
                  } elseif ($variant === 'alt-primary') {
                      $btnClass = 'cb-btn cb-btn-alt-primary';
                  }
                  $href = isset($action['href']) ? (string)$action['href'] : $basePath;
                  $actIcon = isset($action['icon']) ? (string)$action['icon'] : '';
                  $label = isset($action['label']) ? (string)$action['label'] : '返回';
              ?>
              <a class="<?php echo $btnClass; ?>" href="<?php echo status_page_escape($href); ?>">
                <?php if ($actIcon !== ''): ?><i class="fa <?php echo status_page_escape($actIcon); ?>" aria-hidden="true"></i><?php endif; ?>
                <span><?php echo status_page_escape($label); ?></span>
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
      <div>&copy; <?php echo date('Y'); ?> <a href="<?php echo status_page_escape($basePath); ?>"><?php echo status_page_escape($siteTitleRaw); ?></a></div>
      <div class="cb-footer-right">
        <span>状态提示</span>
      </div>
    </div>
  </footer>
  <?php endif; ?>
</div>
<?php if (!$compact): ?>
<script>
(function() {
  var darkBtn = document.getElementById('cbDarkToggle');
  function syncThemeLabel() {
    if (!darkBtn) return;
    var isDark = document.documentElement.classList.contains('cb-dark');
    var label = isDark ? '切换到浅色模式' : '切换到深色模式';
    darkBtn.setAttribute('aria-label', label);
    darkBtn.setAttribute('title', label);
  }
  syncThemeLabel();
  if (darkBtn) {
    darkBtn.addEventListener('click', function() {
      var isDark = document.documentElement.classList.toggle('cb-dark');
      try {
        localStorage.setItem('cb_dark_mode', isDark ? '1' : '0');
      } catch (e) {}
      syncThemeLabel();
    });
  }
})();
</script>
<?php endif; ?>
</body>
</html>
        <?php
        exit;
    }
}
