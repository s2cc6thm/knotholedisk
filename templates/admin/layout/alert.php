<?php

declare(strict_types=1);

use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $message = (string) ($data['message'] ?? '');
    $redirect = (string) ($data['redirect'] ?? '');
    $back = !empty($data['back']);
    $payload = json_encode(
        ['message' => $message, 'redirect' => $redirect, 'back' => $back],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>提示</title>
</head>
<body>
<script type="application/json" id="admin-alert-data"><?= $payload ?></script>
<script src="<?= View::e(Asset::url('js/admin-pages/alert.js', '../assets/')) ?>"></script>
</body>
</html>
<?php
};
