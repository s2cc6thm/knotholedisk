<?php

declare(strict_types=1);

use KnotholeDisk\Support\Asset;
use KnotholeDisk\Support\SitePath;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $pageTitle = (string) ($data['title'] ?? '请输入密码访问');
    $heading = (string) ($data['heading'] ?? '文件已加密');
    $subtitle = (string) ($data['subtitle'] ?? '请输入访问密码以继续操作');
    $buttonText = (string) ($data['buttonText'] ?? '验证密码');
    $formMethod = strtolower((string) ($data['method'] ?? 'post')) === 'get' ? 'get' : 'post';
    $formAction = (string) ($data['action'] ?? '');
    $hiddenFields = is_array($data['hiddenFields'] ?? null) ? $data['hiddenFields'] : [];
    $showError = !empty($data['showError']);
    $errorText = (string) ($data['errorText'] ?? '密码错误，请重试');
    $assetPrefix = (string) ($data['assetPrefix'] ?? SitePath::assetPrefix());
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= View::e(Asset::cdn('font_awesome_css')) ?>">
    <link rel="stylesheet" href="<?= View::e(Asset::url('css/password-gate.css', $assetPrefix)) ?>">
</head>
<body>
    <div class="pwd-card">
        <div class="pwd-icon"><i class="fa fa-lock"></i></div>
        <h1><?= View::e($heading) ?></h1>
        <p><?= View::e($subtitle) ?></p>
        <?php if ($showError): ?>
        <div class="error-msg" role="alert"><i class="fa fa-exclamation-circle"></i> <?= View::e($errorText) ?></div>
        <?php endif; ?>
        <form method="<?= View::e($formMethod) ?>" action="<?= View::e($formAction) ?>">
            <?php foreach ($hiddenFields as $fieldName => $fieldValue): ?>
            <input type="hidden" name="<?= View::e((string) $fieldName) ?>" value="<?= View::e((string) $fieldValue) ?>">
            <?php endforeach; ?>
            <input type="password" name="pwd" id="pwd-input" placeholder="请输入访问密码" autofocus required>
            <button type="submit"><?= View::e($buttonText) ?></button>
        </form>
        <div class="pwd-back">
            <a href="./" data-history-back><i class="fa fa-arrow-left"></i> 返回上一页</a>
        </div>
    </div>
    <script src="<?= View::e(Asset::url('js/password-gate.js', $assetPrefix)) ?>"></script>
</body>
</html>
<?php
};
