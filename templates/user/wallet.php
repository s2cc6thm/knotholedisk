<?php

declare(strict_types=1);

use RainbowDrive\Support\View;
use RainbowDrive\User\WalletDirection;

return static function (array $data): void {
    $balance = (float) ($data['balance'] ?? 0);
    $ledger = is_array($data['ledger'] ?? null) ? $data['ledger'] : [];
    $withdrawals = is_array($data['withdrawals'] ?? null) ? $data['withdrawals'] : [];
    $income = (float) ($data['income'] ?? 0);
    $expense = (float) ($data['expense'] ?? 0);
    $ledgerPager = is_array($data['ledgerPager'] ?? null) ? $data['ledgerPager'] : [];
    $withdrawPager = is_array($data['withdrawPager'] ?? null) ? $data['withdrawPager'] : [];
    $csrf = (string) ($data['csrf'] ?? '');
    $flash = (string) ($data['flash'] ?? '');
    $captcha = (string) ($data['captcha'] ?? '');
?>
<div class="wallet-page">
    <?php View::render('user/partials/center-nav', ['active' => 'wallet']); ?>
    <section class="wallet-hero">
        <div>
            <small>WALLET · 资产中心</small>
            <h1>可用余额</h1>
            <div class="wallet-balance"><span>¥</span><?= number_format($balance, 2) ?></div>
            <p>付费文件收入自动进入钱包，可用于配额商城消费或申请提现。</p>
        </div>
        <div class="wallet-hero-side">
            <div class="wallet-pill"><i class="fa fa-shield"></i> 审核与流水全程留痕</div>
            <i class="fa fa-credit-card"></i>
        </div>
    </section>
    <?php if ($flash !== ''): ?>
    <div class="alert alert-info wallet-flash"><?= View::e($flash) ?></div>
    <?php endif; ?>
    <section class="wallet-grid">
        <div class="wallet-stat in"><span>累计入账（近 30 条）</span><strong>+¥<?= number_format($income, 2) ?></strong></div>
        <div class="wallet-stat out"><span>累计支出（近 30 条）</span><strong>-¥<?= number_format($expense, 2) ?></strong></div>
    </section>
    <div class="wallet-layout">
        <section class="wallet-card">
            <h2>申请提现</h2>
            <p class="sub">提交金额、收款二维码与验证码后进入人工审核。审核未通过时，金额会自动退回钱包。</p>
            <form class="withdraw-form" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                <div>
                    <label>提现金额</label>
                    <input type="number" name="amount" min="0.01" max="<?= View::e(max(0.01, $balance)) ?>" step="0.01" placeholder="最低 0.01 元" required>
                </div>
                <div class="qr-field">
                    <label for="walletQrInput">收款二维码</label>
                    <input class="qr-upload-input" type="file" id="walletQrInput" name="qr" accept="image/png,image/jpeg,image/webp" required aria-describedby="walletQrError">
                    <label class="qr-upload" for="walletQrInput">
                        <span class="qr-upload-icon"><i class="fa fa-qrcode" aria-hidden="true"></i></span>
                        <span class="qr-upload-text"><strong>选择二维码图片</strong><small>支持 PNG、JPG、WEBP，大小不超过 2MB</small></span>
                        <span class="qr-upload-action">选择二维码</span>
                    </label>
                    <div class="qr-preview" id="walletQrPreview" hidden>
                        <img src="" alt="收款二维码预览" id="walletQrPreviewImage">
                        <div class="qr-preview-meta">
                            <strong id="walletQrFileName"></strong>
                            <small id="walletQrNote">点击上方可重新选择</small>
                        </div>
                    </div>
                    <small class="qr-upload-status" id="walletQrStatus" role="status" hidden></small>
                    <span class="qr-upload-error" id="walletQrError" role="alert" hidden></span>
                </div>
                <div>
                    <label>安全验证码</label>
                    <div class="captcha-row">
                        <input name="captcha" inputmode="numeric" autocomplete="off" placeholder="输入右侧验证码" required>
                        <span class="captcha-code"><?= View::e($captcha) ?></span>
                    </div>
                </div>
                <button class="wallet-button"><i class="fa fa-paper-plane"></i> 提交提现审核</button>
            </form>
            <p class="wallet-note">支持 PNG、JPG、WEBP，文件不超过 2MB。提现金额会在提交后暂时冻结。</p>
        </section>
        <section class="wallet-card" id="wallet-ledger">
            <h2>最近流水</h2>
            <p class="sub">记录商城消费、文件销售和提现等资产变化。</p>
            <div class="wallet-list">
                <?php if ($ledger === []): ?>
                <div class="wallet-empty"><i class="fa fa-receipt"></i>暂时没有钱包流水</div>
                <?php else: ?>
                <?php foreach ($ledger as $item): ?>
                <?php
                if (!is_array($item)) {
                    continue;
                }
                $isIn = (string) ($item['direction'] ?? '') === WalletDirection::IN->value;
                $remark = (string) ($item['remark'] ?? '');
                $label = $remark !== '' ? $remark : (string) ($item['transaction_type'] ?? '');
                ?>
                <div class="wallet-item">
                    <div class="wallet-icon <?= $isIn ? '' : 'out' ?>"><i class="fa <?= $isIn ? 'fa-arrow-down' : 'fa-arrow-up' ?>"></i></div>
                    <div class="wallet-main">
                        <b><?= View::e($label) ?></b>
                        <small><?= View::e($item['created_at'] ?? '') ?></small>
                    </div>
                    <div class="wallet-amount <?= $isIn ? '' : 'out' ?>"><?= $isIn ? '+' : '-' ?>¥<?= number_format((float) ($item['amount'] ?? 0), 2) ?></div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php View::render('user/partials/wallet-pager', ['pager' => $ledgerPager]); ?>
        </section>
    </div>
    <section class="wallet-card withdrawals" id="wallet-withdrawals">
        <h2>提现记录</h2>
        <p class="sub">审核结果会通过站内信与已绑定邮箱通知。</p>
        <div class="wallet-list">
            <?php if ($withdrawals === []): ?>
            <div class="wallet-empty"><i class="fa fa-credit-card"></i>尚未提交过提现申请</div>
            <?php else: ?>
            <?php foreach ($withdrawals as $withdrawal): ?>
            <?php
            if (!is_array($withdrawal)) {
                continue;
            }
            $statusRaw = (string) ($withdrawal['status'] ?? '');
            $status = $statusRaw === 'paid' ? 'paid' : ($statusRaw === 'rejected' ? 'rejected' : '');
            $statusLabel = $statusRaw === 'paid' ? '已通过' : ($statusRaw === 'rejected' ? '已打回' : '审核中');
            $rejectReason = (string) ($withdrawal['reject_reason'] ?? '');
            ?>
            <div class="wallet-item">
                <div class="wallet-icon out"><i class="fa fa-money"></i></div>
                <div class="wallet-main">
                    <b>提现申请 <span class="withdrawal-status <?= View::e($status) ?>"><?= View::e($statusLabel) ?></span></b>
                    <small><?= View::e($withdrawal['created_at'] ?? '') ?><?= $rejectReason !== '' ? ' · 原因：' . View::e($rejectReason) : '' ?></small>
                </div>
                <div class="wallet-amount out">-¥<?= number_format((float) ($withdrawal['amount'] ?? 0), 2) ?></div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php View::render('user/partials/wallet-pager', ['pager' => $withdrawPager]); ?>
    </section>
</div>
<?php
};
