<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $actionName = (string) ($data['actionName'] ?? '');
    $actionMeta = is_array($data['actionMeta'] ?? null) ? $data['actionMeta'] : [];
    $method = strtolower((string) ($actionMeta['method'] ?? 'get'));
    $params = is_array($actionMeta['params'] ?? null) ? $actionMeta['params'] : [];
    $returns = is_array($actionMeta['returns'] ?? null) ? $actionMeta['returns'] : [];
?>
<div class="api-endpoint" id="action-<?= View::e($actionName) ?>">
    <div class="endpoint-header">
        <span class="method method-<?= View::e($method) ?>"><?= View::e($actionMeta['method'] ?? 'GET') ?></span>
        <span class="endpoint-url">api.php?action=<?= View::e($actionName) ?></span>
        <span class="endpoint-auth <?= !empty($actionMeta['public']) ? 'is-public' : 'is-private' ?>"><?= !empty($actionMeta['public']) ? '无需 Token' : '需要 Token' ?></span>
    </div>
    <h3><?= View::e($actionMeta['title'] ?? '') ?></h3>
    <p class="endpoint-desc"><?= View::e($actionMeta['desc'] ?? '') ?></p>

    <h4>请求参数</h4>
    <?php if ($params !== []): ?>
    <div class="table-scroll">
        <table class="api-table">
            <thead><tr><th>参数名</th><th>类型</th><th>必填</th><th>说明</th></tr></thead>
            <tbody>
                <?php foreach ($params as $param): ?>
                <tr>
                    <td><code><?= View::e($param[0] ?? '') ?></code></td>
                    <td><?= View::e($param[1] ?? '') ?></td>
                    <td><?= View::e($param[2] ?? '') ?></td>
                    <td><?= View::e($param[3] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="api-empty">无请求参数</p>
    <?php endif; ?>

    <h4>返回 data 字段</h4>
    <div class="table-scroll">
        <table class="api-table">
            <thead><tr><th>字段</th><th>类型</th><th>说明</th></tr></thead>
            <tbody>
                <?php foreach ($returns as $ret): ?>
                <tr>
                    <td><code><?= View::e($ret[0] ?? '') ?></code></td>
                    <td><?= View::e($ret[1] ?? '') ?></td>
                    <td><?= View::e($ret[2] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
};
