<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrf'] ?? '');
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
    </div>
</div>
<?php
};
