<?php
require_once __DIR__ . '/../includes/common.php';
if (!$islogin2) {
    header('Location: login.php');
    exit;
}

$flash = '';
$csrf = csrf_token();
if (empty($_SESSION['withdraw_captcha'])) {
    $_SESSION['withdraw_captcha'] = strval(random_int(1000, 9999));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qrFile = null;
    try {
        if (!checkRefererHost()) {
            throw new Exception('请求来源无效，请刷新页面后重试');
        }
        if (!hash_equals($csrf, (string) ($_POST['csrf_token'] ?? ''))) {
            throw new Exception('请求已失效，请刷新页面后重试');
        }
        if (!hash_equals((string) $_SESSION['withdraw_captcha'], trim((string) ($_POST['captcha'] ?? '')))) {
            throw new Exception('验证码错误');
        }
        $amount = round(floatval($_POST['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new Exception('请输入正确提现金额');
        }
        if (empty($_FILES['qr'])) {
            throw new Exception('请上传收款二维码');
        }
        require_once ROOT . 'includes/withdraw_qr.php';
        $path = withdraw_qr_store_upload($_FILES['qr']);
        $qrFile = ROOT . $path;
        if (!$DB->beginTransaction()) {
            throw new Exception('无法开启提现事务');
        }
        social_wallet_ensure($uid);
        $account = $DB->getRow("SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE", [':uid' => $uid]);
        if (!$account || (float) $account['balance'] < $amount) {
            throw new Exception('钱包余额不足');
        }
        $after = round((float) $account['balance'] - $amount, 2);
        social_db_exec("UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid", [':balance' => $after, ':uid' => $uid], '提现冻结失败');
        social_db_exec("INSERT INTO pre_withdrawal (uid,amount,qr_path,status,created_at) VALUES (:uid,:amount,:qr,'pending_review',NOW())", [':uid' => $uid, ':amount' => $amount, ':qr' => $path], '提现申请创建失败');
        $wid = intval($DB->lastInsertId());
        social_wallet_add_ledger($uid, 'out', 'withdrawal_hold', $amount, $after, null, 'withdrawal', $wid, '提现审核中');
        $DB->commit();
        $mail = marketplace_setting('delay_admin_email');
        if ($mail) {
            marketplace_send_email($mail, '新的提现申请 - ' . $conf['title'], '<p>用户 ' . htmlspecialchars($userrow['username']) . ' 申请提现 ¥' . number_format($amount, 2) . '，请前往后台审核。</p>');
        }
        $flash = '提现申请已提交，管理员审核后会通知你。';
    } catch (Exception $e) {
        try {
            $DB->rollBack();
        } catch (Exception $ignored) {
        }
        $flash = $e->getMessage();
        if ($qrFile && is_file($qrFile)) {
            @unlink($qrFile);
        }
    }
    $_SESSION['withdraw_captcha'] = strval(random_int(1000, 9999));
}

$title = '我的钱包 - ' . $conf['title'];
$balance = social_wallet_balance($uid);
$pageSize = 10;
$ledgerPage = max(1, intval($_GET['ledger_page'] ?? 1));
$withdrawPage = max(1, intval($_GET['withdraw_page'] ?? 1));
$ledgerTotal = intval($DB->getColumn("SELECT COUNT(*) FROM pre_wallet_ledger WHERE uid=:uid", [':uid' => $uid]));
$withdrawTotal = intval($DB->getColumn("SELECT COUNT(*) FROM pre_withdrawal WHERE uid=:uid", [':uid' => $uid]));
$ledgerPages = max(1, (int) ceil($ledgerTotal / $pageSize));
$withdrawPages = max(1, (int) ceil($withdrawTotal / $pageSize));
$ledgerPage = min($ledgerPage, $ledgerPages);
$withdrawPage = min($withdrawPage, $withdrawPages);
$ledgerOffset = ($ledgerPage - 1) * $pageSize;
$withdrawOffset = ($withdrawPage - 1) * $pageSize;
$ledger = $DB->getAll("SELECT * FROM pre_wallet_ledger WHERE uid=:uid ORDER BY id DESC LIMIT $pageSize OFFSET $ledgerOffset", [':uid' => $uid]);
$withdrawals = $DB->getAll("SELECT * FROM pre_withdrawal WHERE uid=:uid ORDER BY id DESC LIMIT $pageSize OFFSET $withdrawOffset", [':uid' => $uid]);
$statLedger = $DB->getAll("SELECT direction,amount FROM pre_wallet_ledger WHERE uid=:uid ORDER BY id DESC LIMIT 30", [':uid' => $uid]);
$income = 0;
$expense = 0;
foreach ($statLedger as $item) {
    if ($item['direction'] === 'in') {
        $income += (float) $item['amount'];
    } else {
        $expense += (float) $item['amount'];
    }
}
$pageUrl = function ($param, $page, $anchor) {
    $query = $_GET;
    $query[$param] = $page;
    return '?' . http_build_query($query) . $anchor;
};
$renderPager = function ($param, $current, $pages, $total, $label, $anchor) use ($pageUrl) {
    if ($pages <= 1) {
        return '';
    }
    $html = '<nav class="wallet-pager" aria-label="' . htmlspecialchars($label) . '"><span class="wallet-pager-summary">第 ' . $current . ' / ' . $pages . ' 页 · 共 ' . $total . ' 条</span><div class="wallet-pager-nav">';
    if ($current > 1) {
        $html .= '<a class="wallet-pager-btn" href="' . htmlspecialchars($pageUrl($param, $current - 1, $anchor)) . '"><i class="fa fa-angle-left"></i> 上一页</a>';
    } else {
        $html .= '<span class="wallet-pager-btn is-disabled"><i class="fa fa-angle-left"></i> 上一页</span>';
    }
    if ($pages <= 7) {
        for ($i = 1; $i <= $pages; $i++) {
            $html .= '<a class="wallet-pager-btn wallet-pager-num' . ($i === $current ? ' is-active' : '') . '" href="' . htmlspecialchars($pageUrl($param, $i, $anchor)) . '"' . ($i === $current ? ' aria-current="page"' : '') . '>' . $i . '</a>';
        }
    } else {
        $show = array_unique(array_filter([1, 2, $current - 1, $current, $current + 1, $pages - 1, $pages], function ($i) use ($pages) {
            return $i >= 1 && $i <= $pages;
        }));
        sort($show);
        $prev = 0;
        foreach ($show as $i) {
            $i = intval($i);
            if ($prev > 0 && $i - $prev > 1) {
                $html .= '<span class="wallet-pager-ellipsis">…</span>';
            }
            $html .= '<a class="wallet-pager-btn wallet-pager-num' . ($i === $current ? ' is-active' : '') . '" href="' . htmlspecialchars($pageUrl($param, $i, $anchor)) . '"' . ($i === $current ? ' aria-current="page"' : '') . '>' . $i . '</a>';
            $prev = $i;
        }
    }
    if ($current < $pages) {
        $html .= '<a class="wallet-pager-btn" href="' . htmlspecialchars($pageUrl($param, $current + 1, $anchor)) . '">下一页 <i class="fa fa-angle-right"></i></a>';
    } else {
        $html .= '<span class="wallet-pager-btn is-disabled">下一页 <i class="fa fa-angle-right"></i></span>';
    }
    $html .= '</div></nav>';
    return $html;
};
$pageCss = ['wallet.css', 'user_center.css'];
include SYSTEM_ROOT . 'header.php';
?>
<div class="wallet-page">
    <?php $centerNavActive = 'wallet'; include __DIR__ . '/_center_nav.php'; ?>
    <section class="wallet-hero">
        <div>
            <small>WALLET · 资产中心</small>
            <h1>可用余额</h1>
            <div class="wallet-balance"><span>¥</span><?php echo number_format($balance, 2); ?></div>
            <p>付费文件收入自动进入钱包，可用于配额商城消费或申请提现。</p>
        </div>
        <div class="wallet-hero-side">
            <div class="wallet-pill"><i class="fa fa-shield"></i> 审核与流水全程留痕</div>
            <i class="fa fa-credit-card"></i>
        </div>
    </section>
    <?php if ($flash): ?>
        <div class="alert alert-info" style="margin-top:18px"><?php echo htmlspecialchars($flash); ?></div>
    <?php endif; ?>
    <section class="wallet-grid">
        <div class="wallet-stat in"><span>累计入账（近 30 条）</span><strong>+¥<?php echo number_format($income, 2); ?></strong></div>
        <div class="wallet-stat out"><span>累计支出（近 30 条）</span><strong>-¥<?php echo number_format($expense, 2); ?></strong></div>
    </section>
    <div class="wallet-layout">
        <section class="wallet-card">
            <h2>申请提现</h2>
            <p class="sub">提交金额、收款二维码与验证码后进入人工审核。审核未通过时，金额会自动退回钱包。</p>
            <form class="withdraw-form" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                <div>
                    <label>提现金额</label>
                    <input type="number" name="amount" min="0.01" max="<?php echo max(0.01, $balance); ?>" step="0.01" placeholder="最低 0.01 元" required>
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
                        <span class="captcha-code"><?php echo $_SESSION['withdraw_captcha']; ?></span>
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
                <?php if (!$ledger): ?>
                    <div class="wallet-empty"><i class="fa fa-receipt"></i>暂时没有钱包流水</div>
                <?php else: ?>
                    <?php foreach ($ledger as $item): $isIn = $item['direction'] === 'in'; ?>
                        <div class="wallet-item">
                            <div class="wallet-icon <?php echo $isIn ? '' : 'out'; ?>"><i class="fa <?php echo $isIn ? 'fa-arrow-down' : 'fa-arrow-up'; ?>"></i></div>
                            <div class="wallet-main">
                                <b><?php echo htmlspecialchars($item['remark'] ?: $item['transaction_type']); ?></b>
                                <small><?php echo htmlspecialchars($item['created_at']); ?></small>
                            </div>
                            <div class="wallet-amount <?php echo $isIn ? '' : 'out'; ?>"><?php echo $isIn ? '+' : '-'; ?>¥<?php echo number_format($item['amount'], 2); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php echo $renderPager('ledger_page', $ledgerPage, $ledgerPages, $ledgerTotal, '最近流水分页', '#wallet-ledger'); ?>
        </section>
    </div>
    <section class="wallet-card withdrawals" id="wallet-withdrawals">
        <h2>提现记录</h2>
        <p class="sub">审核结果会通过站内信与已绑定邮箱通知。</p>
        <div class="wallet-list">
            <?php if (!$withdrawals): ?>
                <div class="wallet-empty"><i class="fa fa-credit-card"></i>尚未提交过提现申请</div>
            <?php else: ?>
                <?php foreach ($withdrawals as $w): $status = $w['status'] === 'paid' ? 'paid' : ($w['status'] === 'rejected' ? 'rejected' : ''); $label = $w['status'] === 'paid' ? '已通过' : ($w['status'] === 'rejected' ? '已打回' : '审核中'); ?>
                    <div class="wallet-item">
                        <div class="wallet-icon out"><i class="fa fa-money"></i></div>
                        <div class="wallet-main">
                            <b>提现申请 <span class="withdrawal-status <?php echo $status; ?>"><?php echo $label; ?></span></b>
                            <small><?php echo htmlspecialchars($w['created_at']); ?><?php echo $w['reject_reason'] ? ' · 原因：' . htmlspecialchars($w['reject_reason']) : ''; ?></small>
                        </div>
                        <div class="wallet-amount out">-¥<?php echo number_format($w['amount'], 2); ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php echo $renderPager('withdraw_page', $withdrawPage, $withdrawPages, $withdrawTotal, '提现记录分页', '#wallet-withdrawals'); ?>
    </section>
</div>
<script src="<?php echo asset_url('js/wallet.js', $assetPrefix); ?>"></script>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
