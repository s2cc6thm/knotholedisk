<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $pager = is_array($data['pager'] ?? null) ? $data['pager'] : [];
    $param = (string) ($pager['param'] ?? '');
    $current = intval($pager['current'] ?? 1);
    $pages = intval($pager['pages'] ?? 1);
    $total = intval($pager['total'] ?? 0);
    $label = (string) ($pager['label'] ?? '');
    $anchor = (string) ($pager['anchor'] ?? '');
    $query = is_array($pager['query'] ?? null) ? $pager['query'] : [];
    if ($pages <= 1 || $param === '') {
        return;
    }
    $url = static function (int $page) use ($query, $param, $anchor): string {
        $params = $query;
        $params[$param] = (string) $page;
        return '?' . http_build_query($params) . $anchor;
    };
    $items = [];
    if ($pages <= 7) {
        for ($i = 1; $i <= $pages; $i++) {
            $items[] = $i;
        }
    } else {
        $candidates = [1, 2, $current - 1, $current, $current + 1, $pages - 1, $pages];
        $show = [];
        foreach ($candidates as $candidate) {
            if ($candidate >= 1 && $candidate <= $pages) {
                $show[$candidate] = $candidate;
            }
        }
        sort($show);
        $previous = 0;
        foreach ($show as $item) {
            $value = intval($item);
            if ($previous > 0 && $value - $previous > 1) {
                $items[] = null;
            }
            $items[] = $value;
            $previous = $value;
        }
    }
?>
<nav class="wallet-pager" aria-label="<?= View::e($label) ?>">
    <span class="wallet-pager-summary">第 <?= $current ?> / <?= $pages ?> 页 · 共 <?= $total ?> 条</span>
    <div class="wallet-pager-nav">
        <?php if ($current > 1): ?>
        <a class="wallet-pager-btn" href="<?= View::e($url($current - 1)) ?>"><i class="fa fa-angle-left"></i> 上一页</a>
        <?php else: ?>
        <span class="wallet-pager-btn is-disabled"><i class="fa fa-angle-left"></i> 上一页</span>
        <?php endif; ?>
        <?php foreach ($items as $item): ?>
        <?php if ($item === null): ?>
        <span class="wallet-pager-ellipsis">…</span>
        <?php else: ?>
        <a class="wallet-pager-btn wallet-pager-num<?= $item === $current ? ' is-active' : '' ?>" href="<?= View::e($url($item)) ?>"<?= $item === $current ? ' aria-current="page"' : '' ?>><?= $item ?></a>
        <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($current < $pages): ?>
        <a class="wallet-pager-btn" href="<?= View::e($url($current + 1)) ?>">下一页 <i class="fa fa-angle-right"></i></a>
        <?php else: ?>
        <span class="wallet-pager-btn is-disabled">下一页 <i class="fa fa-angle-right"></i></span>
        <?php endif; ?>
    </div>
</nav>
<?php
};
