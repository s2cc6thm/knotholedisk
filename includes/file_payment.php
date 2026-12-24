<?php
if (!defined('IN_CRONLITE')) exit();

function file_payment_install_schema() {
    global $DB;
    $queries = [
        "CREATE TABLE IF NOT EXISTS pre_file_entitlement (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            file_id bigint(20) unsigned NOT NULL,
            subject_type varchar(16) NOT NULL,
            subject_id varchar(64) NOT NULL,
            order_id bigint(20) unsigned NOT NULL,
            amount decimal(10,2) NOT NULL DEFAULT 0.00,
            status varchar(16) NOT NULL DEFAULT 'active',
            granted_at datetime NOT NULL,
            revoked_at datetime DEFAULT NULL,
            revoke_reason varchar(255) DEFAULT NULL,
            PRIMARY KEY(id), UNIQUE KEY file_subject(file_id,subject_type,subject_id), KEY order_id(order_id), KEY subject_status(subject_type,subject_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='付费文件访问权益'",
        "ALTER TABLE pre_file ADD COLUMN pay_enabled tinyint(1) NOT NULL DEFAULT 0",
        "ALTER TABLE pre_file ADD COLUMN pay_price decimal(10,2) NOT NULL DEFAULT 0.00",
        "CREATE TABLE IF NOT EXISTS pre_file_payment_order (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_no varchar(48) NOT NULL,
            file_id bigint(20) unsigned NOT NULL,
            owner_uid int(11) unsigned NOT NULL,
            buyer_uid int(11) unsigned DEFAULT NULL,
            buyer_token varchar(64) DEFAULT NULL,
            amount decimal(10,2) NOT NULL,
            payment_type varchar(20) NOT NULL,
            payment_method varchar(20) DEFAULT NULL,
            status varchar(24) NOT NULL DEFAULT 'pending_payment',
            epay_trade_no varchar(100) DEFAULT NULL,
            reject_reason varchar(500) DEFAULT NULL,
            reviewed_by varchar(100) DEFAULT NULL,
            created_at datetime NOT NULL,
            paid_at datetime DEFAULT NULL,
            reviewed_at datetime DEFAULT NULL,
            PRIMARY KEY(id), UNIQUE KEY order_no(order_no), KEY file_buyer(file_id,buyer_uid,status), KEY token_file(file_id,buyer_token,status), KEY status_created(status,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='付费文件订单'",
        "ALTER TABLE pre_file_payment_order ADD COLUMN delay_email_sent_at datetime DEFAULT NULL",
        "CREATE TABLE IF NOT EXISTS pre_withdrawal (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uid int(11) unsigned NOT NULL,
            amount decimal(10,2) NOT NULL,
            qr_path varchar(255) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending_review',
            reject_reason varchar(500) DEFAULT NULL,
            reviewed_by varchar(100) DEFAULT NULL,
            created_at datetime NOT NULL,
            reviewed_at datetime DEFAULT NULL,
            PRIMARY KEY(id), KEY uid_created(uid,created_at), KEY status_created(status,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='钱包提现申请'"
    ];
    foreach ($queries as $sql) { try { $DB->exec($sql); } catch (Exception $e) {} }
}
function file_payment_buyer_token() {
    if (!empty($_COOKIE['file_payment_token']) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE['file_payment_token'])) return $_COOKIE['file_payment_token'];
    $token = hash('sha256', random_bytes(32));
    setcookie('file_payment_token', $token, ['expires'=>time()+31536000,'path'=>'/','secure'=>is_https(),'httponly'=>true,'samesite'=>'Lax']);
    $_COOKIE['file_payment_token'] = $token;
    return $token;
}
function file_payment_is_required($file) { return intval($file['pay_enabled'] ?? 0) === 1 && (float)($file['pay_price'] ?? 0) > 0; }
function file_payment_subject($uid = 0) {
    global $islogin2;
    return $islogin2 && intval($uid) > 0 ? ['user', (string)intval($uid)] : ['guest', file_payment_buyer_token()];
}
function file_payment_grant_entitlement($order) {
    global $DB;
    $subject = intval($order['buyer_uid']) > 0 ? ['user', (string)intval($order['buyer_uid'])] : ['guest', (string)$order['buyer_token']];
    if ($subject[1] === '') throw new Exception('购买方身份缺失');
    return $DB->exec("INSERT INTO pre_file_entitlement (file_id,subject_type,subject_id,order_id,amount,status,granted_at) VALUES (:file_id,:subject_type,:subject_id,:order_id,:amount,'active',NOW()) ON DUPLICATE KEY UPDATE order_id=VALUES(order_id),amount=VALUES(amount),status='active',revoked_at=NULL,revoke_reason=NULL", [':file_id'=>intval($order['file_id']),':subject_type'=>$subject[0],':subject_id'=>$subject[1],':order_id'=>intval($order['id']),':amount'=>$order['amount']]);
}
function file_payment_has_access($file, $uid = 0) {
    global $DB, $islogin2;
    if (!file_payment_is_required($file)) return true;
    if ($islogin2 && intval($uid) === intval($file['uid'])) return true;
    $subject = file_payment_subject($uid);
    $params=[':file_id'=>intval($file['id']), ':subject_type'=>$subject[0], ':subject_id'=>$subject[1]];
    $entitled = (bool)$DB->getColumn("SELECT COUNT(*) FROM pre_file_entitlement WHERE file_id=:file_id AND subject_type=:subject_type AND subject_id=:subject_id AND status='active'", $params);
    if ($entitled) return true;
     
    if ($subject[0] === 'user') return (bool)$DB->getColumn("SELECT COUNT(*) FROM pre_file_payment_order WHERE file_id=:file_id AND buyer_uid=:uid AND status='paid'", [':file_id'=>intval($file['id']),':uid'=>intval($uid)]);
    return (bool)$DB->getColumn("SELECT COUNT(*) FROM pre_file_payment_order WHERE file_id=:file_id AND buyer_token=:token AND status='paid'", [':file_id'=>intval($file['id']),':token'=>$subject[1]]);
}function file_payment_order($file, $paymentType, $paymentMethod = null, $uid = 0) {
    global $DB, $islogin2;
    if (!file_payment_is_required($file)) return false;
    $orderNo='F'.date('YmdHis').strtoupper(substr(bin2hex(random_bytes(6)),0,12));
    $token=$islogin2 ? null : file_payment_buyer_token();
    $ok=$DB->exec("INSERT INTO pre_file_payment_order (order_no,file_id,owner_uid,buyer_uid,buyer_token,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:file_id,:owner_uid,:buyer_uid,:buyer_token,:amount,:payment_type,:payment_method,'pending_payment',NOW())",[
        ':order_no'=>$orderNo,':file_id'=>intval($file['id']),':owner_uid'=>intval($file['uid']),':buyer_uid'=>$islogin2?intval($uid):null,':buyer_token'=>$token,':amount'=>$file['pay_price'],':payment_type'=>$paymentType,':payment_method'=>$paymentMethod
    ]);
    return $ok===false?false:$DB->getRow("SELECT * FROM pre_file_payment_order WHERE order_no=:order_no LIMIT 1",[':order_no'=>$orderNo]);
}
function file_payment_pending_delay_order($fileId, $uid = 0) {
    global $DB, $islogin2;
    $params = [':file_id'=>intval($fileId)];
    $where = 'buyer_token=:token';
    if ($islogin2 && intval($uid) > 0) { $where = 'buyer_uid=:uid'; $params[':uid']=intval($uid); }
    else { $params[':token']=file_payment_buyer_token(); }
    $DB->exec("UPDATE pre_file_payment_order SET status='cancelled' WHERE file_id=:file_id AND payment_type='delay' AND status='pending_payment' AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE) AND ".$where, $params);
    return $DB->getRow("SELECT * FROM pre_file_payment_order WHERE file_id=:file_id AND payment_type='delay' AND status IN ('pending_payment','pending_review') AND ".$where." ORDER BY id DESC LIMIT 1", $params);
}
function file_payment_epay_url($order) {
    global $DB;
    $api = trim(marketplace_setting('epay_api')); $pid = trim(marketplace_setting('epay_pid')); $key = trim(marketplace_setting('epay_key'));
    if (!$api || !$pid || !$key) return false;
    $base = marketplace_base_url();
    $file = $DB->getRow("SELECT hash FROM pre_file WHERE id=:id LIMIT 1", [':id'=>intval($order['file_id'])]);
    $params=['pid'=>$pid,'type'=>$order['payment_method'],'out_trade_no'=>$order['order_no'],'notify_url'=>$base.'pay/file_notify.php','return_url'=>$base.'file_pay.php?hash='.rawurlencode($file['hash'] ?? ''),'name'=>'付费文件','money'=>number_format($order['amount'],2,'.','')];
    $params['sign']=marketplace_epay_sign($params,$key);$params['sign_type']='MD5';
    return rtrim($api,'?').(strpos($api,'?')===false?'?':'&').http_build_query($params);
}
function file_payment_credit_order($orderId, $reviewer='系统') {
    global $DB, $conf;
    if (!$DB->beginTransaction()) return ['code'=>-1,'msg'=>'无法开启支付事务'];
    try {
        $order=$DB->getRow("SELECT * FROM pre_file_payment_order WHERE id=:id FOR UPDATE",[':id'=>intval($orderId)]);
        if(!$order || !in_array($order['status'],['pending_payment','pending_review'],true)) throw new Exception('订单当前不能入账');
        if (!file_payment_grant_entitlement($order)) throw new Exception('文件权益发放失败');
        social_wallet_ensure(intval($order['owner_uid']));
        $account=$DB->getRow("SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE",[':uid'=>intval($order['owner_uid'])]);
        if(!$account) throw new Exception('文件所有者钱包不可用');
        $after=round((float)$account['balance']+(float)$order['amount'],2);
        social_db_exec("UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid",[':balance'=>$after,':uid'=>intval($order['owner_uid'])],'文件收入入账失败');
        social_wallet_add_ledger(intval($order['owner_uid']),'in','file_sale',(float)$order['amount'],$after,null,'file_order',intval($order['id']),'付费文件收入');
        social_db_exec("UPDATE pre_file_payment_order SET status='paid',reviewed_by=:reviewer,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id",[':reviewer'=>$reviewer,':id'=>intval($orderId)],'订单状态更新失败');
        $DB->commit();
    } catch(Exception $e) { $DB->rollBack(); return ['code'=>-1,'msg'=>$e->getMessage()]; }
    if(intval($order['buyer_uid'])>0){
        marketplace_add_message(intval($order['buyer_uid']),'user','付费文件已解锁','订单 '.$order['order_no'].' 已支付完成，文件现可查看与下载。');
        $buyer=$DB->getRow("SELECT email FROM pre_user WHERE uid=:uid LIMIT 1",[':uid'=>intval($order['buyer_uid'])]);
        if(!empty($buyer['email'])) marketplace_send_email($buyer['email'],'付费文件订单已通过 - '.$conf['title'],'<p>订单号：'.htmlspecialchars($order['order_no']).'</p><p>金额：¥'.number_format((float)$order['amount'],2).'</p><p>文件已解锁，现可正常查看与下载。</p>');
    }
    if(intval($order['owner_uid'])>0) marketplace_add_message(intval($order['owner_uid']),'user','付费文件售出','订单 '.$order['order_no'].' 已完成，¥'.number_format((float)$order['amount'],2).' 已入账钱包。');
    return ['code'=>0,'msg'=>'付款已完成，文件已解锁'];
}
function file_payment_wallet_pay($uid, $file) {
    global $DB;
    if (!file_payment_is_required($file)) return ['code'=>-1,'msg'=>'该文件无需付费'];
    if (intval($uid)===intval($file['uid'])) return ['code'=>-1,'msg'=>'不能购买自己的文件'];
    if (!$DB->beginTransaction()) return ['code'=>-1,'msg'=>'无法开启钱包事务'];
    try {
        social_wallet_ensure($uid); social_wallet_ensure(intval($file['uid']));
        $ids=[intval($uid),intval($file['uid'])]; sort($ids);
        $accounts=[]; foreach($ids as $id){$row=$DB->getRow("SELECT uid,balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE",[':uid'=>$id]);if(!$row)throw new Exception('钱包账户不可用');$accounts[$id]=$row;}
        $amount=round((float)$file['pay_price'],2); if((float)$accounts[$uid]['balance']<$amount) throw new Exception('钱包余额不足');
        $order=file_payment_order($file,'wallet',null,$uid); if(!$order) throw new Exception('订单创建失败');
        if (!file_payment_grant_entitlement($order)) throw new Exception('文件权益发放失败');
        $buyerAfter=round((float)$accounts[$uid]['balance']-$amount,2);$ownerAfter=round((float)$accounts[intval($file['uid'])]['balance']+$amount,2);
        social_db_exec("UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid",[':balance'=>$buyerAfter,':uid'=>$uid],'钱包扣款失败');
        social_db_exec("UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid",[':balance'=>$ownerAfter,':uid'=>intval($file['uid'])],'文件收入入账失败');
        social_wallet_add_ledger($uid,'out','file_purchase',$amount,$buyerAfter,intval($file['uid']),'file_order',intval($order['id']),'购买付费文件');
        social_wallet_add_ledger(intval($file['uid']),'in','file_sale',$amount,$ownerAfter,$uid,'file_order',intval($order['id']),'付费文件收入');
        social_db_exec("UPDATE pre_file_payment_order SET status='paid',reviewed_by='钱包支付',reviewed_at=NOW(),paid_at=NOW() WHERE id=:id",[':id'=>intval($order['id'])],'订单完成失败');
        $DB->commit();
    } catch(Exception $e){$DB->rollBack();return ['code'=>-1,'msg'=>$e->getMessage()];}
    return ['code'=>0,'msg'=>'支付成功，文件已解锁','order'=>$order];
}
?>