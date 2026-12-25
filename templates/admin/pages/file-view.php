<?php

declare(strict_types=1);

use RainbowDrive\File\FileViewType;
use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $title = (string) ($data['title'] ?? '文件预览');
    $name = (string) ($data['name'] ?? '');
    $type = (string) ($data['type'] ?? '');
    $viewType = (string) ($data['viewType'] ?? '');
    $viewUrl = (string) ($data['viewUrl'] ?? '');
    $plug = (string) ($data['plug'] ?? '');
    $assetPrefix = (string) ($data['assetPrefix'] ?? '../assets/');
    $isAudio = $viewType === FileViewType::AUDIO->value;
    $isVideo = $viewType === FileViewType::VIDEO->value;
    $cover = Asset::url('img/music.png', $assetPrefix);
    $config = [
        'viewType' => $viewType,
        'name' => $name,
        'url' => $viewUrl,
        'plug' => $plug,
        'cover' => $cover,
    ];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8"/>
  <meta name="renderer" content="webkit">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= View::e($title) ?></title>
  <?php if ($isAudio): ?>
  <link rel="stylesheet" href="<?= View::e(Asset::cdn('aplayer_css')) ?>">
  <?php endif; ?>
  <?php if ($isVideo): ?>
  <link rel="stylesheet" href="<?= View::e(Asset::url('css/ckplayer.css', $assetPrefix)) ?>">
  <?php endif; ?>
  <link rel="stylesheet" href="<?= View::e(Asset::url('css/player.css', $assetPrefix)) ?>">
  <?php if ($isVideo): ?>
  <script src="<?= View::e(Asset::cdn('jquery_js')) ?>"></script>
  <?php endif; ?>
</head>
<body>
<div id="preview" class="player-preview">
  <?php if ($viewType === FileViewType::IMAGE->value): ?>
  <a href="<?= View::e($viewUrl) ?>" title="点击查看原图" target="_blank"><img alt="<?= View::e($name) ?>" src="<?= View::e($viewUrl) ?>" class="image_view"></a>
  <?php elseif ($isAudio): ?>
  <div id="aplayer"></div>
  <?php elseif ($isVideo): ?>
  <div class="videoplayer"></div>
  <?php endif; ?>
</div>
<?php if ($isAudio || $isVideo): ?>
<script type="application/json" id="player-config"><?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
<?php if ($isAudio): ?>
<script src="<?= View::e(Asset::cdn('aplayer_js')) ?>"></script>
<?php endif; ?>
<?php if ($isVideo): ?>
<script src="<?= View::e(Asset::url('js/ckplayer.min.js', $assetPrefix)) ?>"></script>
<?php if ($plug === 'hls.js'): ?>
<script src="<?= View::e(Asset::cdn('hls_js')) ?>"></script>
<?php elseif ($plug === 'flv.js'): ?>
<script src="<?= View::e(Asset::cdn('flv_js')) ?>"></script>
<?php endif; ?>
<?php endif; ?>
<?php if ($isAudio || $isVideo): ?>
<script src="<?= View::e(Asset::url('js/player.js', $assetPrefix)) ?>"></script>
<?php endif; ?>
</body>
</html>
<?php
};
