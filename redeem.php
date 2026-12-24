<?php
include("./includes/common.php");

if(!$conf['userlogin']){
    @header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('未开启用户系统');window.location.href='./';</script>");
}

if(!$islogin2){
    @header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('请先登录');window.location.href='login.php';</script>");
}

$csrf_token = csrf_token();

$title = '卡密兑换 - ' . $conf['title'];

include SYSTEM_ROOT.'header.php';
?>
<style>
.redeem-page {
    max-width: 560px;
    margin: 36px auto;
    padding: 0 20px 48px;
}
.redeem-card {
    background: var(--cb-surface, #fff);
    border: 1px solid var(--cb-border, #e4e7ed);
    border-radius: 8px;
    box-shadow: var(--cb-shadow, 0 1px 2px rgba(62, 68, 74, 0.06));
    overflow: hidden;
}
.redeem-card-header {
    background: var(--cb-light-bg, #f6f7f9);
    border-bottom: 1px solid var(--cb-border, #e4e7ed);
    padding: 32px 24px;
    text-align: center;
    color: var(--cb-heading, #1f2327);
    position: relative;
}
.redeem-card-header::before,
.redeem-card-header::after {
    display: none;
}
.redeem-card-header h1 {
    font-size: 22px;
    font-weight: 700;
    margin: 0 0 8px;
    color: var(--cb-heading, #1f2327);
}
.redeem-card-header p {
    font-size: 14px;
    color: var(--cb-muted, #6c757d);
    margin: 0;
}
.redeem-card-header .gift-icon {
    width: 64px;
    height: 64px;
    margin: 0 auto 16px;
    border-radius: 8px;
    background: #c0e0f1;
    color: #014f77;
    font-size: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.redeem-card-body {
    padding: 24px;
}
.redeem-form {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    gap: 10px;
    margin-bottom: 16px;
}
.redeem-form input {
    flex: 1;
    min-width: 0;
    height: 44px;
    padding: 0 14px;
    border: 1px solid var(--cb-border-strong, #d8dde5);
    border-radius: 6px;
    font-size: 14px;
    background: var(--cb-surface, #fff);
    color: var(--cb-heading, #1f2327);
}
.redeem-form input:focus {
    border-color: #0284c7;
    outline: none;
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
}
.redeem-form button {
    height: 44px;
    padding: 0 22px;
    background: #c0e0f1;
    border: none;
    border-radius: 6px;
    color: #014f77;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.15s ease;
    white-space: nowrap;
    flex-shrink: 0;
}
.redeem-form button:hover {
    background: #9fd0ea;
    color: #013550;
}
.redeem-form button:disabled {
    opacity: 0.7;
    cursor: not-allowed;
}
.redeem-hint {
    color: var(--cb-muted, #6c757d);
    font-size: 13px;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 14px;
    background: var(--cb-light-bg, #f6f7f9);
    border-radius: 6px;
    margin: 0;
}
.redeem-hint i {
    color: #0284c7;
}
.redeem-history {
    margin-top: 24px;
    padding-top: 20px;
    border-top: 1px solid var(--cb-border, #e4e7ed);
}
.redeem-history h3 {
    font-size: 15px;
    font-weight: 700;
    color: var(--cb-heading, #1f2327);
    margin: 0 0 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.redeem-history h3 i {
    color: #0284c7;
}
.redeem-list {
    list-style: none;
    padding: 0;
    margin: 0;
}
.redeem-list li {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 15px;
    background: #f8f9fa;
    border-radius: 10px;
    margin-bottom: 8px;
    font-size: 14px;
}
.redeem-list li:last-child {
    margin-bottom: 0;
}
.redeem-list .card-code {
    color: #333;
    font-family: monospace;
    background: #fff;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 13px;
}
.redeem-list .card-time {
    color: #888;
    font-size: 12px;
}
.redeem-empty {
    text-align: center;
    padding: 30px 20px;
    color: #999;
}
.redeem-empty i {
    font-size: 40px;
    color: #e0e0e0;
    display: block;
    margin-bottom: 12px;
}
.redeem-empty p {
    font-size: 14px;
    margin: 0;
}
.redeem-tips {
    margin-top: 20px;
    padding: 15px;
    background: #fff7ed;
    border-radius: 10px;
    border: 1px solid #fed7aa;
}
.redeem-tips h4 {
    font-size: 14px;
    font-weight: 600;
    color: #c2410c;
    margin: 0 0 10px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.redeem-tips ul {
    margin: 0;
    padding-left: 20px;
    font-size: 13px;
    color: #9a3412;
}
.redeem-tips li {
    margin-bottom: 5px;
}
.redeem-tips li:last-child {
    margin-bottom: 0;
}

@media (max-width: 768px) {
    .redeem-page {
        margin: 20px auto;
        padding: 15px;
    }
    .redeem-card-header {
        padding: 30px 20px;
    }
    .redeem-card-header h1 {
        font-size: 20px;
    }
    .redeem-card-header .gift-icon {
        font-size: 40px;
    }
    .redeem-card-body {
        padding: 20px;
    }
    .redeem-form {
        flex-direction: row;
        flex-wrap: nowrap;
        gap: 8px;
    }
    .redeem-form button {
        width: auto;
        padding: 0 16px;
    }
}
</style>

<div class="redeem-page">
    <div class="redeem-card">
        <div class="redeem-card-header">
            <i class="fa fa-gift gift-icon"></i>
            <h1>卡密兑换</h1>
            <p>输入卡密代码，兑换存储空间和流量</p>
        </div>
        <div class="redeem-card-body">
            <form id="redeemForm" method="post">
                <input type="hidden" name="action" value="redeem_card">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <div class="redeem-form">
                    <input type="text" name="card_code" placeholder="请输入卡密代码" required autocomplete="off">
                    <button type="submit" id="submitBtn"><i class="fa fa-check"></i> 立即兑换</button>
                </div>
                <p class="redeem-hint"><i class="fa fa-info-circle"></i> 兑换成功后，存储空间和流量配额会立即增加。</p>
            </form>

            <?php
            $redeem_list = $DB->query("SELECT card_code, addtime FROM pre_card_redeem WHERE uid='$uid' ORDER BY id DESC LIMIT 10");
            if($redeem_list && $redeem_list->rowCount() > 0):
            ?>
            <div class="redeem-history">
                <h3><i class="fa fa-history"></i> 兑换记录</h3>
                <ul class="redeem-list">
                    <?php while($row = $redeem_list->fetch(PDO::FETCH_ASSOC)): ?>
                    <li>
                        <span class="card-code"><?php echo htmlspecialchars($row['card_code']); ?></span>
                        <span class="card-time"><?php echo $row['addtime']; ?></span>
                    </li>
                    <?php endwhile; ?>
                </ul>
            </div>
            <?php else: ?>
            <div class="redeem-history">
                <h3><i class="fa fa-history"></i> 兑换记录</h3>
                <div class="redeem-empty">
                    <i class="fa fa-inbox"></i>
                    <p>暂无兑换记录</p>
                </div>
            </div>
            <?php endif; ?>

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

<script src="https://s4.zstatic.net/ajax/libs/layer/3.1.1/layer.min.js"></script>
<script>
$(function(){
    $('#redeemForm').on('submit', function(e){
        e.preventDefault();
        var submitBtn = $('#submitBtn');
        var originalText = submitBtn.html();
        submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 兑换中...');
        
        $.ajax({
            type: 'POST',
            url: 'user_center.php',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                if(response.code === 0) {
                    layer.msg(response.msg, {icon: 1});
                    $('input[name="csrf_token"]').val(response.new_csrf || '');
                    setTimeout(function(){ location.reload(); }, 1500);
                } else {
                    layer.msg(response.msg, {icon: 2});
                    submitBtn.prop('disabled', false).html(originalText);
                }
            },
            error: function() {
                layer.msg('网络错误，请稍后重试', {icon: 2});
                submitBtn.prop('disabled', false).html(originalText);
            }
        });
    });
});
</script>
<?php include SYSTEM_ROOT.'footer.php';?>
</body>
</html>
