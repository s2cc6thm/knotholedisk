<?php

declare(strict_types=1);

use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $assetPrefix = (string) ($data['assetPrefix'] ?? 'assets/');
    $message = (string) ($data['message'] ?? '');
    $redirectUrl = (string) ($data['redirectUrl'] ?? './');
    $icon = (int) ($data['icon'] ?? 1);
    $durationMs = (int) ($data['durationMs'] ?? 900);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>提示</title>
    <link href="<?= View::e(Asset::cdn('font_awesome_css')) ?>" rel="stylesheet">
    <link href="<?= View::e(Asset::url('css/layer-theme.css', $assetPrefix)) ?>" rel="stylesheet">
    <script src="<?= View::e(Asset::cdn('jquery_js')) ?>"></script>
    <script src="<?= View::e(Asset::cdn('layer_js')) ?>"></script>
</head>
<body>
<div id="toast-redirect"
     data-message="<?= View::e($message) ?>"
     data-url="<?= View::e($redirectUrl) ?>"
     data-icon="<?= $icon ?>"
     data-duration="<?= $durationMs ?>"></div>
<script src="<?= View::e(Asset::url('js/toast-redirect.js', $assetPrefix)) ?>"></script>
</body>
</html>
<?php
};
