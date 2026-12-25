<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $heading = (string) ($data['heading'] ?? '系统更新');
    $headingIcon = (string) ($data['headingIcon'] ?? 'fa-refresh');
    $cardTitle = (string) ($data['cardTitle'] ?? '更新进度');
    $cardIcon = (string) ($data['cardIcon'] ?? 'fa-download');
    $showWarning = !empty($data['showWarning']);
    $run = $data['run'] ?? null;
    $links = [];
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa <?= View::e($headingIcon) ?>"></i></div>
            <h1><?= View::e($heading) ?></h1>
        </div>
    </div>
    <div class="card update-progress-card">
        <div class="card-header">
            <h3><i class="fa <?= View::e($cardIcon) ?>"></i> <?= View::e($cardTitle) ?></h3>
        </div>
        <div class="card-body">
            <?php if ($showWarning): ?>
            <div class="alert alert-warning">
                <i class="fa fa-exclamation-triangle"></i>
                <strong>注意：</strong>更新过程中请勿关闭页面，建议更新前先备份网站文件和数据库。
            </div>
            <?php endif; ?>
            <div class="update-log"><?php if (is_callable($run)) { $links = (array) $run(); } ?></div>
            <div class="update-actions">
                <?php foreach ($links as $link): ?>
                <a class="<?= View::e((string) ($link['class'] ?? 'btn btn-secondary')) ?>" href="<?= View::e((string) ($link['href'] ?? './')) ?>"><i class="fa <?= View::e((string) ($link['icon'] ?? 'fa-arrow-left')) ?>"></i> <?= View::e((string) ($link['label'] ?? '')) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php
};
