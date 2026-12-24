<?php
if (!defined('IN_CRONLITE')) exit();
function business_install_schema() {
    global $DB;
    $DB->exec("CREATE TABLE IF NOT EXISTS pre_business_event (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, entity_type varchar(32) NOT NULL, entity_id bigint(20) unsigned NOT NULL DEFAULT 0, action varchar(64) NOT NULL, actor_type varchar(20) NOT NULL DEFAULT 'system', actor_id bigint(20) unsigned NOT NULL DEFAULT 0, metadata text NULL, ip varchar(64) DEFAULT NULL, created_at datetime NOT NULL, PRIMARY KEY (id), KEY entity_action (entity_type,entity_id,created_at), KEY actor_created (actor_type,actor_id,created_at), KEY action_created (action,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='业务事件账本'");
}
function business_log_event($entityType, $entityId, $action, array $metadata = [], $actorType = 'system', $actorId = 0) {
    global $DB, $clientip;
    try {$DB->exec('INSERT INTO pre_business_event (entity_type,entity_id,action,actor_type,actor_id,metadata,ip,created_at) VALUES (:type,:id,:action,:actor_type,:actor_id,:metadata,:ip,NOW())',[':type'=>substr((string)$entityType,0,32),':id'=>max(0,intval($entityId)),':action'=>substr((string)$action,0,64),':actor_type'=>substr((string)$actorType,0,20),':actor_id'=>max(0,intval($actorId)),':metadata'=>json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':ip'=>isset($clientip)?substr((string)$clientip,0,64):null]);} catch (Exception $e) {}
}
function file_lifecycle_install_schema() {
    global $DB;
    foreach ([
        "ALTER TABLE pre_file ADD COLUMN lifecycle_status varchar(20) NOT NULL DEFAULT 'active' AFTER block",
        "ALTER TABLE pre_file ADD COLUMN deleted_at datetime DEFAULT NULL AFTER lifecycle_status",
        "ALTER TABLE pre_file ADD COLUMN purge_after datetime DEFAULT NULL AFTER deleted_at",
        "CREATE INDEX idx_file_lifecycle_owner ON pre_file (uid,lifecycle_status,deleted_at)"
    ] as $sql) { try { $DB->exec($sql); } catch (Exception $e) {} }
}
function usage_ledger_install_schema() {
    global $DB;
    $DB->exec("CREATE TABLE IF NOT EXISTS pre_usage_ledger (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, uid int(11) unsigned NOT NULL, usage_type varchar(20) NOT NULL, delta_bytes bigint(20) NOT NULL, reason varchar(64) NOT NULL, file_id bigint(20) unsigned DEFAULT NULL, reference_type varchar(32) DEFAULT NULL, reference_id bigint(20) unsigned DEFAULT NULL, created_at datetime NOT NULL, PRIMARY KEY (id), KEY uid_type_created (uid,usage_type,created_at), KEY file_created (file_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='不可变用量流水'");
    $DB->exec("INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,created_at) SELECT uid,'storage',SUM(size),'migration_baseline',NOW() FROM pre_file WHERE uid>0 AND lifecycle_status='active' AND NOT EXISTS (SELECT 1 FROM pre_usage_ledger WHERE reason='migration_baseline' LIMIT 1) GROUP BY uid");
    $triggers = [
        "DROP TRIGGER IF EXISTS pre_file_usage_after_insert",
        "CREATE TRIGGER pre_file_usage_after_insert AFTER INSERT ON pre_file FOR EACH ROW INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,created_at) SELECT NEW.uid,'storage',NEW.size,'file_created',NEW.id,NOW() WHERE NEW.uid>0 AND (NEW.lifecycle_status IS NULL OR NEW.lifecycle_status='active')",
        "DROP TRIGGER IF EXISTS pre_file_usage_after_delete",
        "CREATE TRIGGER pre_file_usage_after_delete AFTER DELETE ON pre_file FOR EACH ROW INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,created_at) SELECT OLD.uid,'storage',-OLD.size,'file_removed',OLD.id,NOW() WHERE OLD.uid>0 AND (OLD.lifecycle_status IS NULL OR OLD.lifecycle_status='active')",
        "DROP TRIGGER IF EXISTS pre_file_usage_after_update",
        "CREATE TRIGGER pre_file_usage_after_update AFTER UPDATE ON pre_file FOR EACH ROW INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,created_at) SELECT NEW.uid,'storage',CASE WHEN OLD.lifecycle_status='active' AND NEW.lifecycle_status='deleted' THEN -NEW.size WHEN OLD.lifecycle_status='deleted' AND NEW.lifecycle_status='active' THEN NEW.size ELSE 0 END,CASE WHEN OLD.lifecycle_status='active' AND NEW.lifecycle_status='deleted' THEN 'file_recycled' ELSE 'file_restored' END,NEW.id,NOW() WHERE NEW.uid>0 AND ((OLD.lifecycle_status='active' AND NEW.lifecycle_status='deleted') OR (OLD.lifecycle_status='deleted' AND NEW.lifecycle_status='active'))"
    ];
    foreach ($triggers as $sql) { try { $DB->exec($sql); } catch (Exception $e) {} }
}

function usage_ledger_record($uid, $usageType, $deltaBytes, $reason, $fileId = null, $referenceType = null, $referenceId = null) {
    global $DB;
    $uid = intval($uid); $deltaBytes = intval($deltaBytes);
    if ($uid <= 0 || $deltaBytes === 0) return false;
    try {
        return $DB->exec('INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,reference_type,reference_id,created_at) VALUES (:uid,:type,:delta,:reason,:file_id,:ref_type,:ref_id,NOW())', [
            ':uid'=>$uid, ':type'=>substr((string)$usageType,0,20), ':delta'=>$deltaBytes, ':reason'=>substr((string)$reason,0,64), ':file_id'=>$fileId ? intval($fileId) : null, ':ref_type'=>$referenceType ? substr((string)$referenceType,0,32) : null, ':ref_id'=>$referenceId ? intval($referenceId) : null
        ]);
    } catch (Exception $e) { return false; }
}