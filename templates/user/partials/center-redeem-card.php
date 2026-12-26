<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrf'] ?? '');
    $redeemHistory = is_array($data['redeemHistory'] ?? null) ? $data['redeemHistory'] : [];
?>
<div class="section-card" id="center-redeem-card">
    <div class="section-header">
        <i class="fa fa-gift"></i>
        <h3>卡密兑换</h3>
    </div>
    <div class="section-body">
        <form id="redeemForm" method="post">
            <input type="hidden" name="action" value="redeem_card">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
            <div class="redeem-form">
                <input type="text" name="card_code" placeholder="请输入卡密代码" required>
                <button type="submit" class="cb-btn cb-btn-alt-primary">兑换</button>
            </div>
            <p class="redeem-hint"><i class="fa fa-info-circle"></i> 兑换成功后，存储空间和流量配额会立即增加</p>
        </form>
        <div class="redeem-history">
            <div class="redeem-history-head">
                <h4><i class="fa fa-history"></i> 最近兑换记录</h4>
                <span class="redeem-history-count"><?= count($redeemHistory) ?> 条</span>
            </div>
            <?php if ($redeemHistory !== []): ?>
            <ul class="redeem-history-list">
                <?php foreach ($redeemHistory as $row): ?>
                <li class="redeem-history-item">
                    <span class="redeem-history-code"><?= View::e($row['card_code'] ?? '') ?></span>
                    <span class="redeem-history-time"><?= View::e($row['addtime'] ?? '') ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <div class="redeem-history-empty">
                <i class="fa fa-inbox"></i>
                <p>暂无兑换记录</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
};
