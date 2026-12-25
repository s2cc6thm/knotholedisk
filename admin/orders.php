<?php
include '../includes/common.php';
if($islogin!=1){header('Location: login.php');exit;}
$title='订单管理';
$flash='';
$ordersCsrf = csrf_token();
if($_SERVER['REQUEST_METHOD']==='POST') {
    if(!checkRefererHost() || !hash_equals($ordersCsrf, (string)($_POST['csrf_token'] ?? ''))) {
        $flash='请求已失效，请刷新页面后重试';
    } else {
        $action=$_POST['action']??'';
        if($action==='approve') $r=marketplace_apply_order(intval($_POST['id']),$conf['admin_user']);
        elseif($action==='reject') $r=marketplace_reject_order(intval($_POST['id']),$_POST['reason']??'',$conf['admin_user']);
        if(isset($r)) $flash=$r['msg'];
    }
}
$status=trim($_GET['status']??'');
$where='1=1';
$params=[];
if(in_array($status,['pending_payment','pending_review','paid','rejected','cancelled'],true)){
    $where.=' AND o.status=:status';
    $params[':status']=$status;
}
$list=$DB->getAll("SELECT o.*,u.username FROM pre_shop_order o LEFT JOIN pre_user u ON u.uid=o.uid WHERE $where ORDER BY o.id DESC LIMIT 200",$params);
include './head.php';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-list-alt"></i></div>
            <h1>订单管理</h1>
        </div>
    </div>
    <?php if($flash): ?><div class="alert alert-info"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>
    <div class="filter-section">
        <div class="order-filter" role="group" aria-label="筛选订单">
            <a class="<?php echo $status===''?'active':''; ?>" href="orders.php">全部</a>
            <?php foreach(['pending_review'=>'待审核','pending_payment'=>'待支付','paid'=>'已完成','rejected'=>'未通过'] as $k=>$v): ?>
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
                        <th>用户</th>
                        <th>套餐 / 金额</th>
                        <th>付款</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(empty($list)): ?>
                    <tr class="empty-row"><td colspan="6"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-list-alt"></i></div><h3>没有符合条件的订单</h3><p>切换上方筛选，或等待用户下单</p></div></td></tr>
                <?php endif; ?>
                <?php foreach($list as $o): ?>
                    <tr>
                        <td><code><?php echo htmlspecialchars($o['order_no']); ?></code><small><?php echo htmlspecialchars($o['created_at']); ?></small></td>
                        <td>@<?php echo htmlspecialchars($o['username']); ?></td>
                        <td><?php echo htmlspecialchars($o['product_title']); ?><br><b>¥<?php echo number_format($o['amount'],2); ?></b></td>
                        <td><?php echo $o['payment_type']==='delay'?'人工审核':'易支付'; ?><br><?php echo htmlspecialchars(marketplace_payment_labels()[$o['payment_method']]??''); ?></td>
                        <td>
                            <span class="order-status <?php echo htmlspecialchars($o['status']); ?>"><?php echo marketplace_order_status_label($o['status']); ?></span>
                            <?php if($o['reject_reason']): ?><small>原因：<?php echo htmlspecialchars($o['reject_reason']); ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if($o['status']==='pending_review'): ?>
                                <form method="post" style="display:inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($ordersCsrf); ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="id" value="<?php echo $o['id']; ?>">
                                    <button class="btn btn-xs btn-success" onclick="return confirm('确认已收款并发放配额？')">通过并发放</button>
                                </form>
                                <form method="post" class="reject-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($ordersCsrf); ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="id" value="<?php echo $o['id']; ?>">
                                    <input type="hidden" name="reason" value="">
                                    <button type="button" class="btn btn-xs btn-danger js-admin-reject" data-reject-title="不通过订单" data-reject-placeholder="请填写不通过原因" data-reject-tip="提交后订单将标记为未通过，用户可重新下单。" data-reject-confirm="确认不通过">不通过</button>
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
