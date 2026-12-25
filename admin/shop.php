<?php
include '../includes/common.php';
if($islogin!=1){header('Location: login.php');exit;}
$title='套餐管理';
$flash='';
$shopCsrf = csrf_token();
if($_SERVER['REQUEST_METHOD']==='POST'){
    try {
        if(!checkRefererHost() || !isset($_POST['csrf_token']) || !hash_equals($shopCsrf, (string)$_POST['csrf_token'])) throw new Exception('请求已失效，请刷新页面后重试');
        $action=$_POST['action']??'';
        if($action==='save_product'){
            $id=intval($_POST['id']??0);
            $type=$_POST['product_type']??'storage';
            $storage=max(0,floatval($_POST['storage_mb']??0));
            $traffic=max(0,floatval($_POST['traffic_mb']??0));
            $price=floatval($_POST['price']??0);
            if(!in_array($type,['storage','traffic','both'],true)||trim($_POST['title']??'')===''||$price<0||($type==='storage'&&$storage<=0)||($type==='traffic'&&$traffic<=0)||($type==='both'&&($storage<=0||$traffic<=0))) throw new Exception('请完整填写商品信息和对应配额');
            $data=[
                ':title'=>trim($_POST['title']),
                ':description'=>trim($_POST['description']??''),
                ':type'=>$type,
                ':storage'=>intval($storage*1048576),
                ':traffic'=>intval($traffic*1048576),
                ':price'=>number_format($price,2,'.',''),
                ':sort'=>intval($_POST['sort']??0),
                ':status'=>isset($_POST['status'])?1:0,
            ];
            if($id){
                $DB->exec("UPDATE pre_shop_product SET title=:title,description=:description,product_type=:type,storage_quota=:storage,traffic_quota=:traffic,price=:price,sort=:sort,status=:status,updated_at=NOW() WHERE id=:id",$data+[':id'=>$id]);
            } else {
                $DB->exec("INSERT INTO pre_shop_product (title,description,product_type,storage_quota,traffic_quota,price,sort,status,created_at,updated_at) VALUES (:title,:description,:type,:storage,:traffic,:price,:sort,:status,NOW(),NOW())",$data);
            }
            $flash='套餐已保存。';
        } elseif($action==='delete_product'){
            $DB->exec('DELETE FROM pre_shop_product WHERE id=:id',[':id'=>intval($_POST['id'])]);
            $flash='套餐已删除。';
        }
    } catch(Exception $e) {
        $flash=$e->getMessage();
    }
}
$edit=isset($_GET['edit'])?$DB->getRow('SELECT * FROM pre_shop_product WHERE id=:id LIMIT 1',[':id'=>intval($_GET['edit'])]):null;
$products=$DB->getAll('SELECT * FROM pre_shop_product ORDER BY sort DESC,id DESC');
include './head.php';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-shopping-bag"></i></div>
            <h1>套餐管理</h1>
        </div>
    </div>
    <?php if($flash): ?><div class="alert alert-info"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>
    <section class="admin-panel">
        <h3><?php echo $edit?'编辑套餐':'上架套餐'; ?></h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($shopCsrf); ?>">
            <input type="hidden" name="action" value="save_product">
            <input type="hidden" name="id" value="<?php echo intval($edit['id']??0); ?>">
            <label>套餐名称<input class="form-control" name="title" required value="<?php echo htmlspecialchars($edit['title']??''); ?>"></label>
            <label>套餐类型
                <select class="form-control" name="product_type">
                    <option value="storage" <?php echo ($edit['product_type']??'')==='storage'?'selected':''; ?>>存储配额</option>
                    <option value="traffic" <?php echo ($edit['product_type']??'')==='traffic'?'selected':''; ?>>流量配额</option>
                    <option value="both" <?php echo ($edit['product_type']??'')==='both'?'selected':''; ?>>存储 + 流量套餐</option>
                </select>
            </label>
            <div class="two-fields">
                <label>存储（MB）<input class="form-control" type="number" min="0" step="0.01" name="storage_mb" value="<?php echo isset($edit['storage_quota'])?$edit['storage_quota']/1048576:''; ?>"></label>
                <label>流量（MB）<input class="form-control" type="number" min="0" step="0.01" name="traffic_mb" value="<?php echo isset($edit['traffic_quota'])?$edit['traffic_quota']/1048576:''; ?>"></label>
            </div>
            <div class="two-fields">
                <label>价格（元）<input class="form-control" type="number" min="0" step="0.01" required name="price" value="<?php echo htmlspecialchars($edit['price']??''); ?>"></label>
                <label>排序<input class="form-control" type="number" name="sort" value="<?php echo intval($edit['sort']??0); ?>"></label>
            </div>
            <label>说明<textarea class="form-control" name="description" rows="3"><?php echo htmlspecialchars($edit['description']??''); ?></textarea></label>
            <label class="inline-check"><input type="checkbox" name="status" <?php echo !$edit||!empty($edit['status'])?'checked':''; ?>> 上架并在前台显示</label>
            <button class="btn btn-primary"><i class="fa fa-save"></i> 保存套餐</button>
        </form>
    </section>
    <div class="table-section">
        <div class="table-container">
            <table class="data-table order-table table-compact">
                <thead>
                    <tr>
                        <th>套餐</th>
                        <th>配额</th>
                        <th>价格</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if(empty($products)): ?>
                    <tr class="empty-row"><td colspan="5"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-shopping-bag"></i></div><h3>还没有套餐</h3><p>使用上方表单上架第一个套餐</p></div></td></tr>
                <?php endif; ?>
                <?php foreach($products as $p): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($p['title']); ?></td>
                        <td><?php echo marketplace_quota_text($p['storage_quota']); ?> <?php echo marketplace_quota_text($p['traffic_quota']); ?></td>
                        <td>¥<?php echo number_format($p['price'],2); ?></td>
                        <td><span class="order-status <?php echo $p['status']?'paid':'cancelled'; ?>"><?php echo $p['status']?'上架':'下架'; ?></span></td>
                        <td>
                            <div class="inline-action">
                                <a class="btn btn-xs btn-default" href="?edit=<?php echo $p['id']; ?>">编辑</a>
                                <form method="post" onsubmit="return confirm('确定删除？')">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($shopCsrf); ?>">
                                    <input type="hidden" name="action" value="delete_product">
                                    <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                    <button class="btn btn-xs btn-danger">删除</button>
                                </form>
                            </div>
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
