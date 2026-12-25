<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

use RainbowDrive\Database\ConnectionInterface;

final class LegacySchemaSocial
{
    public static function installSocial(ConnectionInterface $db): void
    {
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='红包领取记录'",
        ];
        foreach ($queries as $sql) {
            $db->exec($sql);
        }
    }
}
