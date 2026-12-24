<?php
include '../includes/common.php';
if($islogin!=1){header('Location: login.php');exit;}
$flash='';
$csrf=csrf_token();
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!checkRefererHost()) $flash='请求来源无效，请刷新页面后重试。';
    elseif(!hash_equals($csrf,(string)($_POST['csrf_token']??''))) $flash='请求已失效，请刷新页面后重试。';
    else {
        $id=intval($_POST['id']??0);
        $action=$_POST['action']??'';
        $row=$DB->getRow("SELECT o.*,f.name,f.hash,u.username,u.nickname,u.email FROM pre_file_payment_order o LEFT JOIN pre_file f ON f.id=o.file_id LEFT JOIN pre_user u ON u.uid=o.buyer_uid WHERE o.id=:id LIMIT 1",[':id'=>$id]);
        if(!$row||$row['payment_type']!=='delay'||$row['status']!=='pending_review') $flash='订单不存在、未提交审核或已经处理。';
        elseif($action==='approve'){
            $r=file_payment_credit_order($id,$conf['admin_user']);
            $flash=$r['msg'];
        } elseif($action==='reject'){
            $reason=trim($_POST['reason']??'');
            if($reason==='') $flash='请填写不通过原因';
            elseif(mb_strlen($reason,'UTF-8')>500) $flash='不通过原因不能超过 500 个字符';
            else {
                $done=$DB->exec("UPDATE pre_file_payment_order SET status='rejected',reject_reason=:reason,reviewed_by=:by,reviewed_at=NOW() WHERE id=:id AND status='pending_review'",[':reason'=>$reason,':by'=>$conf['admin_user'],':id'=>$id]);
                if(!$done) $flash='订单已被其他管理员处理。';
                else {
                    if(intval($row['buyer_uid'])>0){
                        $content='订单号：'.$row['order_no']."\n\n付费文件订单未通过审核。原因：\n".$reason;
                        marketplace_add_message(intval($row['buyer_uid']),'user','付费文件订单未通过',$content);
                        if(!empty($row['email'])) marketplace_send_email($row['email'],'付费文件订单未通过 - '.$conf['title'],'<p>订单号：'.htmlspecialchars($row['order_no']).'</p><p>原因：'.nl2br(htmlspecialchars($reason)).'</p>');
                    }
                    $flash='已打回订单'.(intval($row['buyer_uid'])>0?'，并已通知用户。':'。');
                }
            }
        } else $flash='无效操作。';
    }
}
$status=trim($_GET['status']??'');
$where='1=1';
$params=[];
if(in_array($status,['pending_payment','pending_review','paid','rejected','cancelled'],true)){
    $where.=' AND o.status=:status';
    $params[':status']=$status;
}
$list=$DB->getAll("SELECT o.*,f.name,f.hash,u.username,u.nickname,u.email FROM pre_file_payment_order o LEFT JOIN pre_file f ON f.id=o.file_id LEFT JOIN pre_user u ON u.uid=o.buyer_uid WHERE $where ORDER BY o.id DESC LIMIT 200",$params);
$title='付费文件订单';
include './head.php';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-lock"></i></div>
            <h1>付费文件订单</h1>
        </div>
    </div>
    <?php if($flash): ?><div class="alert alert-info"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>
    <div class="filter-section">
        <div class="order-filter" role="group" aria-label="筛选订单">
            <a class="<?php echo $status===''?'active':''; ?>" href="file_orders.php">全部</a>
            <?php foreach(['pending_payment'=>'等待支付','pending_review'=>'待人工审核','paid'=>'已完成','rejected'=>'未通过','cancelled'=>'已取消'] as $k=>$v): ?>
                <a class="<?php echo $status===$k?'active':''; ?>" href="?status=<?php echo $k; ?>"><?php echo $v; ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table order-table">
                <thead>
                    <tr>
                        <th>订单</th>
                        <th>文件 / 买家</th>
                        <th>金额 / 方式</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(empty($list)): ?>
                    <tr class="empty-row"><td colspan="5"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-lock"></i></div><h3>还没有付费文件订单</h3><p>用户购买付费文件后会显示在这里</p></div></td></tr>
                <?php endif; ?>
                <?php foreach($list as $o): ?>
                    <tr>
                        <td><code><?php echo htmlspecialchars($o['order_no']); ?></code><small><?php echo htmlspecialchars($o['created_at']); ?></small></td>
                        <td>
                            <?php echo htmlspecialchars($o['name']?:'文件已删除'); ?><br>
                            <small><?php echo htmlspecialchars($o['nickname']?:($o['username']?:'访客')); ?><?php if(!empty($o['email'])): ?> · <?php echo htmlspecialchars($o['email']); ?><?php endif; ?></small>
                        </td>
                        <td>¥<?php echo number_format((float)$o['amount'],2); ?><br><small><?php echo htmlspecialchars($o['payment_type'].($o['payment_method']?' / '.$o['payment_method']:'')); ?></small></td>
                        <td>
                            <span class="order-status <?php echo htmlspecialchars($o['status']); ?>"><?php echo htmlspecialchars(marketplace_order_status_label($o['status'])); ?></span>
                            <?php if($o['reject_reason']): ?><small><?php echo htmlspecialchars($o['reject_reason']); ?></small><?php endif; ?>
                            <?php if($o['reviewed_by']): ?><small><?php echo htmlspecialchars($o['reviewed_by']); ?> · <?php echo htmlspecialchars((string)$o['reviewed_at']); ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if($o['status']==='pending_review'&&$o['payment_type']==='delay'): ?>
                                <form method="post" style="display:inline" onsubmit="return confirm('确认已收款并为买家解锁文件？')">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                    <input type="hidden" name="id" value="<?php echo intval($o['id']); ?>">
                                    <button class="btn btn-xs btn-success" name="action" value="approve">通过并解锁</button>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                                    <input type="hidden" name="id" value="<?php echo intval($o['id']); ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="reason" value="">
                                    <button type="button" class="btn btn-xs btn-danger js-admin-reject" data-reject-title="打回付费文件订单" data-reject-placeholder="请填写不通过原因，提交后会通知买家" data-reject-tip="提交后订单将标记为未通过，并通过站内信和邮箱通知买家。" data-reject-confirm="确认打回">打回</button>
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
