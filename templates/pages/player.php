<?php

declare(strict_types=1);

use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $title = (string) ($data['title'] ?? '播放器');
    $viewType = (string) ($data['viewType'] ?? 'video');
    $name = (string) ($data['name'] ?? '');
    $url = (string) ($data['url'] ?? '');
    $plug = (string) ($data['plug'] ?? '');
    $cover = (string) ($data['cover'] ?? 'assets/img/music.png');
    $isAudio = $viewType === 'audio';
    $isVideo = $viewType === 'video';
    $config = [
        'viewType' => $viewType,
        'name' => $name,
        'url' => $url,
        'plug' => $plug,
        'cover' => $cover,
    ];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="renderer" content="webkit">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= View::e($title) ?></title>
  <script src="<?= View::e(Asset::url('js/theme-init.js', 'assets/')) ?>"></script>
  <?php if ($isAudio): ?>
  <link rel="stylesheet" href="<?= View::e(Asset::cdn('aplayer_css')) ?>">
  <?php endif; ?>
  <?php if ($isVideo): ?>
  <link rel="stylesheet" href="<?= View::e(Asset::url('css/ckplayer.css', 'assets/')) ?>">
  <?php endif; ?>
  <link rel="stylesheet" href="<?= View::e(Asset::url('css/player.css', 'assets/')) ?>">
  <script src="<?= View::e(Asset::cdn('jquery_js')) ?>"></script>
</head>
<body>
<div id="preview" class="player-preview">
  <?php if ($isAudio): ?>
  <div id="aplayer"></div>
  <?php elseif ($isVideo): ?>
  <div class="videoplayer"></div>
  <?php endif; ?>
</div>
<script type="application/json" id="player-config"><?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php if ($isAudio): ?>
<script src="<?= View::e(Asset::cdn('aplayer_js')) ?>"></script>
<?php endif; ?>
<?php if ($isVideo): ?>
<script src="<?= View::e(Asset::url('js/ckplayer.min.js', 'assets/')) ?>"></script>
<?php if ($plug === 'hls.js'): ?>
<script src="<?= View::e(Asset::cdn('hls_js')) ?>"></script>
<?php elseif ($plug === 'flv.js'): ?>
<script src="<?= View::e(Asset::cdn('flv_js')) ?>"></script>
<?php endif; ?>
<?php endif; ?>
<script src="<?= View::e(Asset::url('js/player.js', 'assets/')) ?>"></script>
</body>
</html>
<?php
};
