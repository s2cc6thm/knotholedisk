<?php
include '../includes/common.php';
if($islogin!=1){header('Location: login.php');exit;}
function operations_safe_column($sql, $params = []) { global $DB; try { return $DB->getColumn($sql,$params); } catch (Exception $e) { return 0; } }
function operations_safe_all($sql, $params = []) { global $DB; try { return $DB->getAll($sql,$params) ?: []; } catch (Exception $e) { return []; } }
$fileStats=operations_safe_all("SELECT lifecycle_status,COUNT(*) total,COALESCE(SUM(size),0) bytes FROM pre_file GROUP BY lifecycle_status");
$pendingPurge=operations_safe_column("SELECT COUNT(*) FROM pre_file WHERE lifecycle_status='deleted' AND purge_after IS NOT NULL AND purge_after<=NOW()");
$pendingWithdrawals=operations_safe_column("SELECT COUNT(*) FROM pre_withdrawal WHERE status='pending_review'");
$pendingShopOrders=operations_safe_column("SELECT COUNT(*) FROM pre_shop_order WHERE status IN ('pending_payment','pending_review')");
$pendingFileOrders=operations_safe_column("SELECT COUNT(*) FROM pre_file_payment_order WHERE status IN ('pending_payment','pending_review')");
$blobMismatch=operations_safe_column("SELECT COUNT(*) FROM pre_storage_blob b LEFT JOIN (SELECT hash,COUNT(*) refs FROM pre_file GROUP BY hash) f ON f.hash=b.hash WHERE b.ref_count<>COALESCE(f.refs,0)");
$usageMismatch=operations_safe_all("SELECT u.uid,u.username,u.storage_used,COALESCE(f.bytes,0) actual_bytes,COALESCE(l.bytes,0) ledger_bytes FROM pre_user u LEFT JOIN (SELECT uid,SUM(size) bytes FROM pre_file WHERE lifecycle_status='active' GROUP BY uid) f ON f.uid=u.uid LEFT JOIN (SELECT uid,SUM(delta_bytes) bytes FROM pre_usage_ledger WHERE usage_type='storage' GROUP BY uid) l ON l.uid=u.uid WHERE u.storage_used<>COALESCE(f.bytes,0) OR COALESCE(l.bytes,0)<>COALESCE(f.bytes,0) ORDER BY u.uid DESC LIMIT 50");
$walletMismatch=operations_safe_all("SELECT a.uid,u.username,a.balance,l.balance_after FROM pre_wallet_account a INNER JOIN (SELECT x.uid,x.balance_after FROM pre_wallet_ledger x INNER JOIN (SELECT uid,MAX(id) id FROM pre_wallet_ledger GROUP BY uid) latest ON latest.id=x.id) l ON l.uid=a.uid LEFT JOIN pre_user u ON u.uid=a.uid WHERE a.balance<>l.balance_after ORDER BY a.uid DESC LIMIT 50");
$eventCount=operations_safe_column("SELECT COUNT(*) FROM pre_business_event");
$usageEvents=operations_safe_column("SELECT COUNT(*) FROM pre_usage_ledger");
$title='运营核对';include './head.php';
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-heartbeat"></i></div>
            <h1>运营核对</h1>
        </div>
        <div class="page-actions">
            <a href="recycle_cron.php" class="btn btn-secondary"><i class="fa fa-clock-o"></i> 回收站清理任务</a>
            <a href="withdrawals.php" class="btn btn-primary"><i class="fa fa-credit-card"></i> 提现审核</a>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue">
                    <i class="fa fa-trash-o"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo intval($pendingPurge); ?></div>
                    <div class="stat-label">待清理回收站</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-credit-card"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo intval($pendingWithdrawals); ?></div>
                    <div class="stat-label">待审核提现</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-shopping-bag"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo intval($pendingShopOrders); ?></div>
                    <div class="stat-label">待处理商城订单</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-lock"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo intval($pendingFileOrders); ?></div>
                    <div class="stat-label">待处理文件订单</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-folder-open"></i> 文件与存储</h3>
        </div>
        <div class="table-container">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th>状态</th>
                        <th>文件数</th>
                        <th>逻辑大小</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($fileStats)): ?>
                    <tr class="empty-row">
                        <td colspan="3">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i class="fa fa-heartbeat"></i></div>
                                <h3>暂无文件数据</h3>
                                <p>还没有文件入库</p>
                            </div>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach($fileStats as $stat): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($stat['lifecycle_status']?:'active'); ?></td>
                        <td><?php echo intval($stat['total']); ?></td>
                        <td><?php echo size_format(intval($stat['bytes'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer">
            <div class="batch-actions">
                <span class="stat-pill">Blob 引用计数不一致 <strong class="<?php echo $blobMismatch?'text-danger':'text-success'; ?>"><?php echo intval($blobMismatch); ?></strong> 个</span>
                <span class="stat-pill">业务事件 <?php echo intval($eventCount); ?> 条</span>
                <span class="stat-pill">用量流水 <?php echo intval($usageEvents); ?> 条</span>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-database"></i> 存储配额 / 用量账本差异</h3>
        </div>
        <div class="card-body">
            <p class="text-muted" style="margin:0;">“实际”以当前活跃文件汇总为准；“账本”以迁移基线及后续流水为准。</p>
            <?php if(!$usageMismatch): ?>
            <p class="text-success" style="margin:12px 0 0;"><i class="fa fa-check-circle"></i> 未发现差异。</p>
            <?php endif; ?>
        </div>
        <?php if($usageMismatch): ?>
        <div class="table-container">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th>用户</th>
                        <th>用户计数</th>
                        <th>活跃文件实际值</th>
                        <th>账本累计</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($usageMismatch as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['username']?:('UID '.$row['uid'])); ?></td>
                        <td><?php echo size_format(intval($row['storage_used'])); ?></td>
                        <td><?php echo size_format(intval($row['actual_bytes'])); ?></td>
                        <td><?php echo size_format(intval($row['ledger_bytes'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-credit-card"></i> 钱包余额 / 最近流水差异</h3>
        </div>
        <?php if(!$walletMismatch): ?>
        <div class="card-body">
            <p class="text-success" style="margin:0;"><i class="fa fa-check-circle"></i> 未发现差异。</p>
        </div>
        <?php else: ?>
        <div class="table-container">
            <table class="data-table data-table-compact">
                <thead>
                    <tr>
                        <th>用户</th>
                        <th>账户余额</th>
                        <th>最近流水余额</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($walletMismatch as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['username']?:('UID '.$row['uid'])); ?></td>
                        <td>¥<?php echo number_format((float)$row['balance'],2); ?></td>
                        <td>¥<?php echo number_format((float)$row['balance_after'],2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
</body></html>
