<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

use Exception;
use RainbowDrive\Database\ConnectionInterface;

final class LegacySchemaBaseline
{
    public static function installMarketplace(ConnectionInterface $db): void
    {
        LegacySchemaMarketplace::installMarketplace($db);
    }

    public static function installSocial(ConnectionInterface $db): void
    {
        LegacySchemaSocial::installSocial($db);
    }

    public static function installFilePayment(ConnectionInterface $db): void
    {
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
            'ALTER TABLE pre_file ADD COLUMN pay_enabled tinyint(1) NOT NULL DEFAULT 0',
            'ALTER TABLE pre_file ADD COLUMN pay_price decimal(10,2) NOT NULL DEFAULT 0.00',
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
            'ALTER TABLE pre_file_payment_order ADD COLUMN delay_email_sent_at datetime DEFAULT NULL',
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='钱包提现申请'",
        ];
        foreach ($queries as $sql) {
            try {
                $db->exec($sql);
            } catch (Exception) {
            }
        }
    }

    public static function installFileShare(ConnectionInterface $db): void
    {
        try {
            $columns = $db->getAll('SHOW COLUMNS FROM pre_file');
            $exists = [];
            foreach ((array) $columns as $column) {
                if (!empty($column['Field'])) {
                    $exists[$column['Field']] = true;
                }
            }
            if (!isset($exists['direct_share_enabled'])) {
                $db->exec("ALTER TABLE pre_file ADD COLUMN direct_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启直链'");
            }
            if (!isset($exists['normal_share_enabled'])) {
                $db->exec("ALTER TABLE pre_file ADD COLUMN normal_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启普通分享链接'");
                $db->exec("UPDATE pre_file SET normal_share_enabled=1 WHERE share_key IS NOT NULL AND share_key<>''");
            }
            if (!isset($exists['share_expires_at'])) {
                $db->exec("ALTER TABLE pre_file ADD COLUMN share_expires_at datetime DEFAULT NULL COMMENT '分享链接失效时间'");
            }
            try {
                $db->exec('CREATE INDEX idx_file_public_share ON pre_file (direct_share_enabled, normal_share_enabled, share_expires_at)');
            } catch (Exception) {
            }
        } catch (Exception) {
        }
    }

    public static function installBusiness(ConnectionInterface $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS pre_business_event (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, entity_type varchar(32) NOT NULL, entity_id bigint(20) unsigned NOT NULL DEFAULT 0, action varchar(64) NOT NULL, actor_type varchar(20) NOT NULL DEFAULT 'system', actor_id bigint(20) unsigned NOT NULL DEFAULT 0, metadata text NULL, ip varchar(64) DEFAULT NULL, created_at datetime NOT NULL, PRIMARY KEY (id), KEY entity_action (entity_type,entity_id,created_at), KEY actor_created (actor_type,actor_id,created_at), KEY action_created (action,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='业务事件账本'");
    }

    public static function installFileLifecycle(ConnectionInterface $db): void
    {
        foreach ([
            "ALTER TABLE pre_file ADD COLUMN lifecycle_status varchar(20) NOT NULL DEFAULT 'active' AFTER block",
            'ALTER TABLE pre_file ADD COLUMN deleted_at datetime DEFAULT NULL AFTER lifecycle_status',
            'ALTER TABLE pre_file ADD COLUMN purge_after datetime DEFAULT NULL AFTER deleted_at',
            'CREATE INDEX idx_file_lifecycle_owner ON pre_file (uid,lifecycle_status,deleted_at)',
        ] as $sql) {
            try {
                $db->exec($sql);
            } catch (Exception) {
            }
        }
    }

    public static function installBlob(ConnectionInterface $db): void
    {
        $queries = [
            "CREATE TABLE IF NOT EXISTS pre_storage_blob (
                hash char(32) NOT NULL,
                size bigint(20) unsigned NOT NULL DEFAULT 0,
                ref_count bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY (hash), KEY ref_count (ref_count)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='物理存储对象引用表'",
            'INSERT INTO pre_storage_blob (hash,size,ref_count,created_at,updated_at) SELECT hash,MAX(size),COUNT(*),NOW(),NOW() FROM pre_file GROUP BY hash ON DUPLICATE KEY UPDATE size=VALUES(size),ref_count=VALUES(ref_count),updated_at=NOW()',
            'DROP TRIGGER IF EXISTS pre_file_blob_after_insert',
            'CREATE TRIGGER pre_file_blob_after_insert AFTER INSERT ON pre_file FOR EACH ROW INSERT INTO pre_storage_blob (hash,size,ref_count,created_at,updated_at) VALUES (NEW.hash,NEW.size,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE size=VALUES(size),ref_count=ref_count+1,updated_at=NOW()',
            'DROP TRIGGER IF EXISTS pre_file_blob_after_delete',
            'CREATE TRIGGER pre_file_blob_after_delete AFTER DELETE ON pre_file FOR EACH ROW UPDATE pre_storage_blob SET ref_count=IF(ref_count>0,ref_count-1,0),updated_at=NOW() WHERE hash=OLD.hash',
        ];
        foreach ($queries as $sql) {
            try {
                $db->exec($sql);
            } catch (Exception) {
            }
        }
    }

    public static function installUsageLedger(ConnectionInterface $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS pre_usage_ledger (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, uid int(11) unsigned NOT NULL, usage_type varchar(20) NOT NULL, delta_bytes bigint(20) NOT NULL, reason varchar(64) NOT NULL, file_id bigint(20) unsigned DEFAULT NULL, reference_type varchar(32) DEFAULT NULL, reference_id bigint(20) unsigned DEFAULT NULL, created_at datetime NOT NULL, PRIMARY KEY (id), KEY uid_type_created (uid,usage_type,created_at), KEY file_created (file_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='不可变用量流水'");
        $db->exec("INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,created_at) SELECT uid,'storage',SUM(size),'migration_baseline',NOW() FROM pre_file WHERE uid>0 AND lifecycle_status='active' AND NOT EXISTS (SELECT 1 FROM pre_usage_ledger WHERE reason='migration_baseline' LIMIT 1) GROUP BY uid");
        $triggers = [
            'DROP TRIGGER IF EXISTS pre_file_usage_after_insert',
            "CREATE TRIGGER pre_file_usage_after_insert AFTER INSERT ON pre_file FOR EACH ROW INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,created_at) SELECT NEW.uid,'storage',NEW.size,'file_created',NEW.id,NOW() WHERE NEW.uid>0 AND (NEW.lifecycle_status IS NULL OR NEW.lifecycle_status='active')",
            'DROP TRIGGER IF EXISTS pre_file_usage_after_delete',
            "CREATE TRIGGER pre_file_usage_after_delete AFTER DELETE ON pre_file FOR EACH ROW INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,created_at) SELECT OLD.uid,'storage',-OLD.size,'file_removed',OLD.id,NOW() WHERE OLD.uid>0 AND (OLD.lifecycle_status IS NULL OR OLD.lifecycle_status='active')",
            'DROP TRIGGER IF EXISTS pre_file_usage_after_update',
            "CREATE TRIGGER pre_file_usage_after_update AFTER UPDATE ON pre_file FOR EACH ROW INSERT INTO pre_usage_ledger (uid,usage_type,delta_bytes,reason,file_id,created_at) SELECT NEW.uid,'storage',CASE WHEN OLD.lifecycle_status='active' AND NEW.lifecycle_status='deleted' THEN -NEW.size WHEN OLD.lifecycle_status='deleted' AND NEW.lifecycle_status='active' THEN NEW.size ELSE 0 END,CASE WHEN OLD.lifecycle_status='active' AND NEW.lifecycle_status='deleted' THEN 'file_recycled' ELSE 'file_restored' END,NEW.id,NOW() WHERE NEW.uid>0 AND ((OLD.lifecycle_status='active' AND NEW.lifecycle_status='deleted') OR (OLD.lifecycle_status='deleted' AND NEW.lifecycle_status='active'))",
        ];
        foreach ($triggers as $sql) {
            try {
                $db->exec($sql);
            } catch (Exception) {
            }
        }
    }

    public static function installWebdav(ConnectionInterface $db): bool
    {
        if ($db->exec("CREATE TABLE IF NOT EXISTS pre_webdav_account (id int(11) unsigned NOT NULL AUTO_INCREMENT,uid int(11) unsigned NOT NULL,name varchar(80) NOT NULL,username varchar(48) NOT NULL,password_hash varchar(255) NOT NULL,root_folder_id int(11) unsigned NOT NULL DEFAULT 0,enabled tinyint(1) NOT NULL DEFAULT 1,created_at datetime NOT NULL,updated_at datetime NOT NULL,PRIMARY KEY(id),UNIQUE KEY username(username),KEY uid(uid)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") === false) {
            return false;
        }
        $columns = $db->getAll('SHOW COLUMNS FROM pre_webdav_account');
        if ($columns === false) {
            return false;
        }
        $columnNames = array_column($columns, 'Field');
        if (!in_array('id', $columnNames, true)) {
            if ($db->exec('ALTER TABLE pre_webdav_account DROP PRIMARY KEY, ADD id int(11) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, ADD KEY uid(uid)') === false) {
                return false;
            }
        }
        if (!in_array('name', $columnNames, true)) {
            if ($db->exec("ALTER TABLE pre_webdav_account ADD name varchar(80) NOT NULL DEFAULT 'WebDAV' AFTER uid") === false) {
                return false;
            }
        }
        return true;
    }
}
