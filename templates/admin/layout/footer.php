<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;
use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $pageJs = is_array($data['pageJs'] ?? null) ? $data['pageJs'] : [];
    $cdnJs = is_array($data['cdnJs'] ?? null) ? $data['cdnJs'] : [];
    if (Auth::isAdmin()) {
?>
<script src="<?= View::e(Asset::url('js/admin-sidebar.js', '../assets/')) ?>"></script>
<script src="<?= View::e(Asset::url('js/cb-select.js', '../assets/')) ?>"></script>
<script src="<?= View::e(Asset::url('js/admin-reject.js', '../assets/')) ?>"></script>
<?php
    }
?>
<script src="<?= View::e(Asset::url('js/admin-pages/page-data.js', '../assets/')) ?>"></script>
<?php foreach ($cdnJs as $cdnKey): ?>
<script src="<?= View::e(Asset::cdn((string) $cdnKey)) ?>"></script>
<?php endforeach; ?>
<?php foreach ($pageJs as $jsFile): ?>
<script src="<?= View::e(Asset::url('js/' . (string) $jsFile, '../assets/')) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
};
