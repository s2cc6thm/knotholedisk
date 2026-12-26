<?php

declare(strict_types=1);

use KnotholeDisk\Support\Asset;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $nav = is_array($data['nav'] ?? null) ? $data['nav'] : [];
    $pageJs = is_array($data['pageJs'] ?? null) ? $data['pageJs'] : [];
    $cdnJs = is_array($data['cdnJs'] ?? null) ? $data['cdnJs'] : [];
    $assetPrefix = (string) ($nav['assetPrefix'] ?? 'assets/');
    $siteHome = (string) ($nav['siteHome'] ?? './');
?>
    </div>
  </main>
  <footer id="cb-footer">
    <div class="cb-footer-inner">
      <div>
        &copy; <?= date('Y') ?> <a href="<?= View::e($siteHome) ?>"><?= View::e($conf['title'] ?? '') ?></a>
      </div>
      <div class="cb-footer-right">
        <?php if (!empty($conf['analytics_code'])): ?><span><?= $conf['analytics_code'] ?></span><?php endif; ?>
      </div>
    </div>
  </footer>
</div>
<script src="<?= View::e(Asset::cdn('bootstrap_js')) ?>"></script>
<?php foreach ($cdnJs as $cdnKey): ?>
<script src="<?= View::e(Asset::cdn((string) $cdnKey)) ?>"></script>
<?php endforeach; ?>
<script src="<?= View::e(Asset::url('js/footer.js', $assetPrefix)) ?>"></script>
<script src="<?= View::e(Asset::url('js/select.js', $assetPrefix)) ?>"></script>
<?php foreach ($pageJs as $jsFile): ?>
<script src="<?= View::e(Asset::url('js/' . (string) $jsFile, $assetPrefix)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
};
