<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrf'] ?? '');
    $flash = (string) ($data['flash'] ?? '');
    $flashType = (string) ($data['flashType'] ?? 'info');
    $pending = (int) ($data['pending'] ?? 0);
    $cronUrl = (string) ($data['cronUrl'] ?? '');
    $settings = is_array($data['orderCleanupSettings'] ?? null) ? $data['orderCleanupSettings'] : [];
    $overview = is_array($data['orderCleanupOverview'] ?? null) ? $data['orderCleanupOverview'] : [];
    $due = is_array($overview['due'] ?? null) ? $overview['due'] : [];
    $recent = is_array($overview['recent'] ?? null) ? $overview['recent'] : [];
    $categories = [
        'file' => ['title' => '付费文件订单', 'field' => 'order_cleanup_file_days'],
        'shop' => ['title' => '商城/套餐订单', 'field' => 'order_cleanup_shop_days'],
        'withdrawal' => ['title' => '提现审核', 'field' => 'order_cleanup_withdraw_days'],
    ];
    $categoryTitles = ['file' => '付费文件订单', 'shop' => '商城/套餐订单', 'withdrawal' => '提现审核'];
?>
<div class="main-content recycle-cron-page">
    <div class="page-header">
        <h1 class="page-title"><i class="fa fa-clock-o"></i> 回收站清理任务</h1>
        <p class="page-desc">按自定义保留天数处理回收站文件和历史订单。每类每次最多检查 200 条，重复执行安全。</p>
    </div>
    <?php if ($flash !== ''): ?><div class="alert <?= $flashType === 'error' ? 'alert-danger' : 'alert-info' ?>" role="status"><?= View::e($flash) ?></div><?php endif; ?>
    <section class="admin-panel">
        <div class="panel-row">
            <div class="panel-row-icon"><i class="fa fa-trash-o"></i></div>
            <div class="panel-row-body">
                <h3>回收站文件</h3>
                <p>已到期但尚未删除的回收站文件，执行下面的 Cron 地址后才会真正移除。</p>
            </div>
            <span class="stat-pill"><?= $pending ?> 个待清理文件</span>
        </div>
    </section>
    <section class="admin-panel">
        <h3>订单清理配置</h3>
        <p class="help-block">填写 0 表示永久保存且不处理；填写任意正整数表示订单创建满对应天数后执行一次到期提醒，并按关联数据安全策略清理。</p>
        <form method="post" action="" class="recycle-cron-config-form">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="save_order_cleanup">
            <?php foreach ($categories as $key => $category): ?>
                <div class="recycle-cron-config-row">
                    <label for="<?= View::e($category['field']) ?>"><?= View::e($category['title']) ?>保留天数</label>
                    <div class="recycle-cron-config-control">
                        <input class="form-control" id="<?= View::e($category['field']) ?>" name="<?= View::e($category['field']) ?>" type="number" min="0" step="1" inputmode="numeric" required value="<?= (int) ($settings[$key] ?? 0) ?>">
                        <span>天</span>
                    </div>
                    <span class="recycle-cron-config-due">当前待处理 <?= (int) ($due[$key] ?? 0) ?> 条</span>
                </div>
            <?php endforeach; ?>
            <div class="recycle-cron-config-actions">
                <button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> 保存订单清理配置</button>
            </div>
        </form>
    </section>
    <section class="admin-panel">
        <h3>最近到期提醒</h3>
        <?php if ($recent === []): ?>
            <p class="help-block">暂无到期提醒记录。</p>
        <?php else: ?>
            <div class="recycle-cron-log-wrap">
                <table class="recycle-cron-log-table">
                    <thead><tr><th>类别</th><th>订单</th><th>用户 ID</th><th>状态</th><th>提醒时间</th><th>清理结果</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $entry): ?>
                        <?php $category = (string) ($entry['category'] ?? ''); $reason = trim((string) ($entry['retention_reason'] ?? '')); ?>
                        <tr>
                            <td><?= View::e($categoryTitles[$category] ?? $category) ?></td>
                            <td><?= View::e((string) ($entry['order_summary'] ?? '')) ?></td>
                            <td><?= (int) ($entry['order_uid'] ?? 0) ?></td>
                            <td><?= View::e((string) ($entry['order_status'] ?? '')) ?></td>
                            <td><?= View::e((string) ($entry['reminded_at'] ?? '')) ?></td>
                            <td><?= $reason === '' ? '已清理 ' . View::e((string) ($entry['cleaned_at'] ?? '')) : View::e($reason) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <section class="admin-panel">
        <h3>Cron 地址</h3>
        <div class="copy-row">
            <input type="text" class="form-control" id="cronUrl" value="<?= View::e($cronUrl) ?>" readonly>
            <button type="button" class="btn btn-secondary" id="copyCron"><i class="fa fa-clipboard"></i> 复制</button>
        </div>
        <p class="help-block">宝塔计划任务：新建「访问 URL」类型任务，粘贴上面的地址，建议每小时执行一次。请勿向他人泄露该链接。</p>
    </section>
    <section class="admin-panel">
        <h3>Token 安全</h3>
        <p class="help-block admin-help-tight">轮换后旧链接立即失效，需要到宝塔计划任务里替换成新地址。</p>
        <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
            <button class="btn btn-warning" name="action" value="rotate" data-confirm="更新后旧 Cron 链接会立即失效，确定继续？"><i class="fa fa-refresh"></i> 轮换 Cron Token</button>
        </form>
    </section>
</div>
<?php
};
