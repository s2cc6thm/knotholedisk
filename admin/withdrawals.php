<?php
include '../includes/common.php';
require_once '../includes/withdraw_qr.php';
if($islogin!=1){header('Location: login.php');exit;}
if(isset($_GET['qr'])){
    $qrId=intval($_GET['qr']);
    $qrRow=$qrId>0?$DB->getRow("SELECT qr_path FROM pre_withdrawal WHERE id=:id LIMIT 1",[':id'=>$qrId]):null;
    $qrPath=$qrRow?withdraw_qr_resolve_path($qrRow['qr_path']):null;
    if(!$qrPath){
        render_status_page([
            'code' => 404,
            'badge' => '404',
            'tone' => 'warning',
            'icon' => 'fa-qrcode',
            'title' => '收款二维码不存在',
            'message' => '该提现记录对应的二维码文件未找到或已被清理。',
            'actions' => [
                ['label' => '返回提现管理', 'href' => './withdrawals.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
            ],
        ]);
    }
    $qrInfo=@getimagesize($qrPath);
    $qrMime=($qrInfo&&!empty($qrInfo['mime'])&&in_array($qrInfo['mime'],['image/jpeg','image/png','image/webp'],true))?$qrInfo['mime']:'image/jpeg';
    $qrExt=$qrMime==='image/png'?'png':($qrMime==='image/webp'?'webp':'jpg');
    header('Content-Type: '.$qrMime);
    header('Content-Length: '.filesize($qrPath));
    header('Content-Disposition: inline; filename="withdraw-qr-'.$qrId.'.'.$qrExt.'"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($qrPath);
    exit;
}
if(empty($_SESSION['admin_withdraw_csrf'])) $_SESSION['admin_withdraw_csrf']=bin2hex(random_bytes(32));
$withdrawCsrf=$_SESSION['admin_withdraw_csrf'];
$flash='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!checkRefererHost()) $flash='请求来源无效，请刷新页面后重试。';
    elseif(!hash_equals($withdrawCsrf,(string)($_POST['csrf_token']??''))) $flash='请求已失效，请刷新页面后重试';
    else {
        $id=intval($_POST['id']??0);
        $action=$_POST['action']??'';
        $reason=trim($_POST['reason']??'');
        $row=null;
        if($action==='reject'&&$reason==='') $flash='请填写打回原因';
        elseif($action==='reject'&&mb_strlen($reason,'UTF-8')>500) $flash='打回原因不能超过 500 个字符';
        else {
            try {
                if(!$DB->beginTransaction()) throw new Exception('无法开启审核事务');
                $row=$DB->getRow("SELECT * FROM pre_withdrawal WHERE id=:id FOR UPDATE",[':id'=>$id]);
                if(!$row||$row['status']!=='pending_review') throw new Exception('申请不存在或已处理');
                if($action==='approve'){
                    social_db_exec("UPDATE pre_withdrawal SET status='paid',reviewed_by=:by,reviewed_at=NOW() WHERE id=:id",[':by'=>$conf['admin_user'],':id'=>$id],'审核状态更新失败');
                    $DB->commit();
                    business_log_event('withdrawal',$id,'withdrawal.approved',['uid'=>intval($row['uid']),'amount'=>(float)$row['amount']],'admin',0);
                    $amountText='¥'.number_format((float)$row['amount'],2);
                    marketplace_add_message($row['uid'],'user','提现审核通过','提现申请 #'.$id.'（'.$amountText.'）已审核通过，请留意收款账户。');
                    $user=$DB->getRow("SELECT email FROM pre_user WHERE uid=:uid",[':uid'=>$row['uid']]);
                    if(!empty($user['email'])) marketplace_send_email($user['email'],'提现审核通过 - '.$conf['title'],'<p>您的提现申请 #'.$id.' 已审核通过。</p><p>金额：'.$amountText.'</p><p>请留意收款账户到账情况。</p>');
                    $flash='已通过提现申请，并已通知用户';
                } elseif($action==='reject'){
                    social_wallet_ensure($row['uid']);
                    $account=$DB->getRow("SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE",[':uid'=>$row['uid']]);
                    if(!$account) throw new Exception('用户钱包不可用');
                    $after=round((float)$account['balance']+(float)$row['amount'],2);
                    social_db_exec("UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid",[':balance'=>$after,':uid'=>$row['uid']],'退款失败');
                    social_wallet_add_ledger($row['uid'],'in','withdrawal_refund',$row['amount'],$after,null,'withdrawal',$id,'提现打回：'.$reason);
                    social_db_exec("UPDATE pre_withdrawal SET status='rejected',reject_reason=:reason,reviewed_by=:by,reviewed_at=NOW() WHERE id=:id",[':reason'=>$reason,':by'=>$conf['admin_user'],':id'=>$id],'状态更新失败');
                    $DB->commit();
                    business_log_event('withdrawal',$id,'withdrawal.rejected',['uid'=>intval($row['uid']),'amount'=>(float)$row['amount'],'reason'=>$reason],'admin',0);
                    marketplace_add_message($row['uid'],'user','提现审核未通过','提现申请 #'.$id.' 未通过，金额已退回钱包。原因：'.$reason);
                    $user=$DB->getRow("SELECT email FROM pre_user WHERE uid=:uid",[':uid'=>$row['uid']]);
                    if(!empty($user['email'])) marketplace_send_email($user['email'],'提现审核未通过 - '.$conf['title'],'<p>您的提现申请 #'.$id.' 未通过，金额已退回钱包。</p><p>原因：'.nl2br(htmlspecialchars($reason)).'</p>');
                    $flash='已打回并退款，同时已通知用户';
                } else throw new Exception('无效操作');
            } catch(Exception $e) {
                try{$DB->rollBack();}catch(Exception $ignored){}
                $flash=$e->getMessage();
            }
        }
    }
}
$status=trim($_GET['status']??'');
$where='1=1';
$params=[];
if(in_array($status,['pending_review','paid','rejected'],true)){
    $where.=' AND w.status=:status';
    $params[':status']=$status;
}
$list=$DB->getAll("SELECT w.*,u.username,u.nickname,u.email FROM pre_withdrawal w LEFT JOIN pre_user u ON u.uid=w.uid WHERE $where ORDER BY w.id DESC LIMIT 200",$params);
$title='提现审核';
include './head.php';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-credit-card"></i></div>
            <h1>提现审核</h1>
        </div>
    </div>
    <?php if($flash): ?><div class="alert alert-info"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>
    <div class="filter-section">
        <div class="order-filter" role="group" aria-label="筛选提现申请">
            <a class="<?php echo $status===''?'active':''; ?>" href="withdrawals.php">全部</a>
            <?php foreach(['pending_review'=>'审核中','paid'=>'已通过','rejected'=>'已打回'] as $k=>$v): ?>
                <a class="<?php echo $status===$k?'active':''; ?>" href="?status=<?php echo $k; ?>"><?php echo $v; ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table order-table">
                <thead>
                    <tr>
                        <th>用户</th>
                        <th>金额</th>
                        <th>收款二维码</th>
                        <th>状态</th>
                        <th>申请时间</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(empty($list)): ?>
                    <tr class="empty-row"><td colspan="6"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-credit-card"></i></div><h3>还没有提现申请</h3><p>用户申请提现后会显示在这里</p></div></td></tr>
                <?php endif; ?>
                <?php foreach($list as $w): ?>
                    <tr>
                        <td>
                            <?php echo htmlspecialchars($w['nickname']?:($w['username']?:'未知用户')); ?><br>
                            <small><?php echo htmlspecialchars($w['username']?:''); ?><?php if(!empty($w['email'])): ?> · <?php echo htmlspecialchars($w['email']); ?><?php endif; ?></small>
                        </td>
                        <td>¥<?php echo number_format((float)$w['amount'],2); ?></td>
                        <td><a target="_blank" rel="noopener" href="withdrawals.php?qr=<?php echo intval($w['id']); ?>">查看二维码</a></td>
                        <td>
                            <span class="order-status <?php echo htmlspecialchars($w['status']); ?>">
                                <?php echo $w['status']==='pending_review'?'审核中':($w['status']==='paid'?'已通过':'已打回'); ?>
                            </span>
                            <?php if($w['reject_reason']): ?><small><?php echo htmlspecialchars($w['reject_reason']); ?></small><?php endif; ?>
                            <?php if($w['reviewed_by']): ?><small><?php echo htmlspecialchars($w['reviewed_by']); ?> · <?php echo htmlspecialchars((string)$w['reviewed_at']); ?></small><?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($w['created_at']); ?></td>
                        <td>
                            <?php if($w['status']==='pending_review'): ?>
                                <form method="post" style="display:inline" onsubmit="return confirm('确认已向用户付款并标记为已通过？')">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($withdrawCsrf); ?>">
                                    <input type="hidden" name="id" value="<?php echo intval($w['id']); ?>">
                                    <button class="btn btn-xs btn-success" name="action" value="approve">通过</button>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($withdrawCsrf); ?>">
                                    <input type="hidden" name="id" value="<?php echo intval($w['id']); ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="reason" value="">
                                    <button type="button" class="btn btn-xs btn-danger js-admin-reject" data-reject-title="打回提现申请" data-reject-placeholder="请填写打回原因，金额将退回钱包并通知用户" data-reject-tip="打回后申请金额将自动退回用户钱包，并通过站内信和邮箱通知用户。" data-reject-confirm="确认打回">打回</button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
