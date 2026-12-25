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
<link rel="stylesheet" href="assets/css/redeem.css?v=1">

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
            $redeem_list = $DB->query("SELECT card_code, addtime FROM pre_card_redeem WHERE uid=:uid ORDER BY id DESC LIMIT 10", [':uid'=>$uid]);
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
