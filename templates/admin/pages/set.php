<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $mod = (string) ($data['mod'] ?? 'site');
    $currentTitle = (string) ($data['currentTitle'] ?? '');
    $csrf = (string) ($data['csrf'] ?? '');
?>
<div class="container">
  <div class="page-header-section">
    <div class="page-title">
      <div class="page-title-icon"><i class="fa fa-cog"></i></div>
      <h1><?= View::e($currentTitle) ?></h1>
    </div>
  </div>
  <div class="settings-content">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
    <?php View::render('admin/pages/settings/' . $mod, $data); ?>
  </div>
</div>
<?php
};
