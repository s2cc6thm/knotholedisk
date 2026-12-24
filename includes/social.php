<?php



if (!defined('IN_CRONLITE')) exit();

function social_install_schema() {
    global $DB;
    $queries = [
        "CREATE TABLE IF NOT EXISTS pre_social_friend (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            requester_uid int(11) unsigned NOT NULL,
            recipient_uid int(11) unsigned NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'pending',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY pair_unique (requester_uid,recipient_uid), KEY recipient_status (recipient_uid,status), KEY requester_status (requester_uid,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='社交好友关系'",
        "CREATE TABLE IF NOT EXISTS pre_social_group (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(80) NOT NULL,
            notice varchar(500) DEFAULT NULL,
            owner_uid int(11) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id), KEY owner_uid (owner_uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='社交群组'",
        "CREATE TABLE IF NOT EXISTS pre_social_group_member (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            group_id bigint(20) unsigned NOT NULL,
            uid int(11) unsigned NOT NULL,
            role varchar(16) NOT NULL DEFAULT 'member',
            joined_at datetime NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY group_user (group_id,uid), KEY uid_group (uid,group_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='群成员'",
        "CREATE TABLE IF NOT EXISTS pre_social_message (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_type varchar(12) NOT NULL,
            sender_uid int(11) unsigned NOT NULL,
            recipient_uid int(11) unsigned DEFAULT NULL,
            group_id bigint(20) unsigned DEFAULT NULL,
            message_type varchar(20) NOT NULL DEFAULT 'text',
            content text NULL,
            file_id bigint(20) unsigned DEFAULT NULL,
            amount decimal(12,2) DEFAULT NULL,
            reference_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id), KEY direct_box (conversation_type,sender_uid,recipient_uid,id), KEY group_box (group_id,id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='社交聊天消息'",
        "CREATE TABLE IF NOT EXISTS pre_social_group_file (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            group_id bigint(20) unsigned NOT NULL,
            file_id bigint(20) unsigned NOT NULL,
            uploader_uid int(11) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY group_file (group_id,file_id), KEY group_created (group_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='群文件'",
        "CREATE TABLE IF NOT EXISTS pre_wallet_account (
            uid int(11) unsigned NOT NULL,
            balance decimal(12,2) NOT NULL DEFAULT 0.00,
            updated_at datetime NOT NULL,
            PRIMARY KEY (uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户钱包'",
        "CREATE TABLE IF NOT EXISTS pre_wallet_ledger (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uid int(11) unsigned NOT NULL,
            direction varchar(8) NOT NULL,
            transaction_type varchar(32) NOT NULL,
            amount decimal(12,2) NOT NULL,
            balance_after decimal(12,2) NOT NULL,
            counterparty_uid int(11) unsigned DEFAULT NULL,
            reference_type varchar(30) DEFAULT NULL,
            reference_id bigint(20) unsigned DEFAULT NULL,
            remark varchar(255) DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id), KEY uid_created (uid,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='钱包账本'",
        "CREATE TABLE IF NOT EXISTS pre_wallet_red_packet (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            sender_uid int(11) unsigned NOT NULL,
            group_id bigint(20) unsigned DEFAULT NULL,
            total_amount decimal(12,2) NOT NULL,
            packet_count int(11) NOT NULL DEFAULT 1,
            claimed_count int(11) NOT NULL DEFAULT 0,
            claimed_amount decimal(12,2) NOT NULL DEFAULT 0.00,
            status varchar(16) NOT NULL DEFAULT 'active',
            greeting varchar(120) DEFAULT NULL,
            created_at datetime NOT NULL,
            expires_at datetime DEFAULT NULL,
            PRIMARY KEY (id), KEY group_status (group_id,status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='社交红包'",
        "CREATE TABLE IF NOT EXISTS pre_wallet_red_packet_claim (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            packet_id bigint(20) unsigned NOT NULL,
            uid int(11) unsigned NOT NULL,
            amount decimal(12,2) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY packet_user (packet_id,uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='红包领取记录'"
    ];
    foreach ($queries as $sql) { $DB->exec($sql); }
}
function social_enabled() {
    global $conf;
    return isset($conf['social_enabled']) && $conf['social_enabled'] === '1';
}
function social_db_exec($sql, $params, $message) {
    global $DB;
    try {
        return $DB->exec($sql, $params);
    } catch (Throwable $e) {
        throw new Exception($message . '：' . $e->getMessage());
    }
}
function social_wallet_ensure($uid) {
    global $DB;
    $uid = intval($uid);
    if ($uid <= 0) throw new Exception('无效的钱包账户');
    social_db_exec("INSERT IGNORE INTO pre_wallet_account (uid,balance,updated_at) VALUES (:uid,0,NOW())", [':uid'=>$uid], '钱包账户初始化失败');
}
function social_wallet_balance($uid) {
    global $DB;
    social_wallet_ensure($uid);
    $balance = $DB->getColumn("SELECT balance FROM pre_wallet_account WHERE uid=:uid", [':uid'=>intval($uid)]);
    return $balance === false ? 0.0 : (float)$balance;
}
function social_wallet_add_ledger($uid, $direction, $type, $amount, $balance, $counterparty = null, $referenceType = null, $referenceId = null, $remark = null) {
    return social_db_exec("INSERT INTO pre_wallet_ledger (uid,direction,transaction_type,amount,balance_after,counterparty_uid,reference_type,reference_id,remark,created_at) VALUES (:uid,:direction,:type,:amount,:balance,:counterparty,:reference_type,:reference_id,:remark,NOW())", [
        ':uid'=>intval($uid), ':direction'=>$direction, ':type'=>$type, ':amount'=>$amount, ':balance'=>$balance,
        ':counterparty'=>$counterparty ? intval($counterparty) : null, ':reference_type'=>$referenceType, ':reference_id'=>$referenceId, ':remark'=>$remark
    ], '钱包账本记录失败');
}
function social_are_friends($uid, $otherUid) {
    global $DB;
    return (bool)$DB->getColumn("SELECT COUNT(*) FROM pre_social_friend WHERE status='accepted' AND ((requester_uid=:requester_one AND recipient_uid=:recipient_one) OR (requester_uid=:requester_two AND recipient_uid=:recipient_two))", [
        ':requester_one'=>intval($uid), ':recipient_one'=>intval($otherUid),
        ':requester_two'=>intval($otherUid), ':recipient_two'=>intval($uid)
    ]);
}
function social_group_member($groupId, $uid) {
    global $DB;
    return $DB->getRow("SELECT * FROM pre_social_group_member WHERE group_id=:group_id AND uid=:uid LIMIT 1", [':group_id'=>intval($groupId), ':uid'=>intval($uid)]);
}
function social_send_message($senderUid, $type, $targetId, $messageType, $content = '', $fileId = null, $amount = null, $referenceId = null) {
    global $DB;
    $senderUid = intval($senderUid); $targetId = intval($targetId);
    if (!in_array($messageType, ['text','file','transfer','red_packet','notice'], true)) return ['code'=>-1,'msg'=>'不支持的消息类型'];
    if ($type === 'direct') {
        if (!$targetId || !social_are_friends($senderUid, $targetId)) return ['code'=>-1,'msg'=>'仅可向好友发送消息'];
        $params = [':type'=>'direct', ':sender'=>$senderUid, ':recipient'=>$targetId, ':group_id'=>null, ':message_type'=>$messageType, ':content'=>$content, ':file_id'=>$fileId, ':amount'=>$amount, ':reference_id'=>$referenceId];
    } elseif ($type === 'group') {
        if (!$targetId || !social_group_member($targetId, $senderUid)) return ['code'=>-1,'msg'=>'你不在该群聊中'];
        $params = [':type'=>'group', ':sender'=>$senderUid, ':recipient'=>null, ':group_id'=>$targetId, ':message_type'=>$messageType, ':content'=>$content, ':file_id'=>$fileId, ':amount'=>$amount, ':reference_id'=>$referenceId];
    } else return ['code'=>-1,'msg'=>'会话不存在'];
    if ($DB->exec("INSERT INTO pre_social_message (conversation_type,sender_uid,recipient_uid,group_id,message_type,content,file_id,amount,reference_id,created_at) VALUES (:type,:sender,:recipient,:group_id,:message_type,:content,:file_id,:amount,:reference_id,NOW())", $params) === false) {
        return ['code'=>-1,'msg'=>'消息发送失败'.($DB->error() ? '：'.$DB->error() : '')];
    }
    return ['code'=>0,'id'=>intval($DB->lastInsertId()),'msg'=>'发送成功'];
}
?>