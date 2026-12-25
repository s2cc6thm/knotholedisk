<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $type = (string) ($data['type'] ?? 'info');
    $text = (string) ($data['text'] ?? '');
    $icons = [
        'success' => 'check-circle',
        'error' => 'times-circle',
        'warning' => 'exclamation-triangle',
        'info' => 'info-circle',
    ];
    $icon = $icons[$type] ?? 'info-circle';
?>
<div class="update-message <?= View::e($type) ?>"><i class="fa fa-<?= View::e($icon) ?>"></i> <?= View::e($text) ?></div>
<?php
};
