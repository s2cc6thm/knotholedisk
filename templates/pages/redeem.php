<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $history = is_array($data['history'] ?? null) ? $data['history'] : [];
    $csrfToken = (string) ($data['csrfToken'] ?? '');
?>
<div class="redeem-page">
    <div class="redeem-card">
        <div class="redeem-card-header">
            <i class="fa fa-gift gift-icon"></i>
            <h1>卡密兑换</h1>
            <p>输入卡密代码，兑换存储空间和流量</p>
        </div>
        <div class="redeem-card-body">
            <form id="redeemForm" method="post" action="ajax.php?act=redeem_card">
                <input type="hidden" name="action" value="redeem_card">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
                <div class="redeem-form">
                    <input type="text" name="card_code" placeholder="请输入卡密代码" required autocomplete="off">
                    <button type="submit" id="submitBtn"><i class="fa fa-check"></i> 立即兑换</button>
                </div>
                <p class="redeem-hint"><i class="fa fa-info-circle"></i> 兑换成功后，存储空间和流量配额会立即增加。</p>
            </form>

            <div class="redeem-history">
                <h3><i class="fa fa-history"></i> 兑换记录</h3>
                <?php if ($history !== []): ?>
                <ul class="redeem-list">
                    <?php foreach ($history as $row): ?>
                    <li>
                        <span class="card-code"><?= View::e($row['card_code'] ?? '') ?></span>
                        <span class="card-time"><?= View::e($row['addtime'] ?? '') ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <div class="redeem-empty">
                    <i class="fa fa-inbox"></i>
                    <p>暂无兑换记录</p>
                </div>
                <?php endif; ?>
            </div>

            <div class="redeem-tips">
                <h4><i class="fa fa-lightbulb-o"></i> 使用说明</h4>
                <ul>
                    <li>卡密可通过购买或参与活动获取</li>
                    <li>每个卡密只能兑换一次</li>
                    <li>兑换成功后存储和流量将立即到账</li>
                    <li>如有问题请联系管理员</li>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php
};
