<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

use RainbowDrive\Database\ConnectionInterface;

final class LegacySchemaMarketplace
{
    public static function installMarketplace(ConnectionInterface $db): void
    {
        $queries = [
            "CREATE TABLE IF NOT EXISTS pre_shop_product (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                title varchar(120) NOT NULL,
                description text NULL,
                product_type varchar(20) NOT NULL DEFAULT 'storage',
                storage_quota bigint(20) unsigned NOT NULL DEFAULT 0,
                traffic_quota bigint(20) unsigned NOT NULL DEFAULT 0,
                price decimal(10,2) NOT NULL DEFAULT 0.00,
                sort int(11) NOT NULL DEFAULT 0,
                status tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY (id), KEY status_sort (status, sort)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='配额商城商品'",
            "CREATE TABLE IF NOT EXISTS pre_shop_order (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                order_no varchar(40) NOT NULL,
                uid int(11) unsigned NOT NULL,
                product_id bigint(20) unsigned NOT NULL,
                product_title varchar(120) NOT NULL,
                product_type varchar(20) NOT NULL,
                storage_quota bigint(20) unsigned NOT NULL DEFAULT 0,
                traffic_quota bigint(20) unsigned NOT NULL DEFAULT 0,
                amount decimal(10,2) NOT NULL DEFAULT 0.00,
                payment_type varchar(20) NOT NULL,
                payment_method varchar(20) DEFAULT NULL,
                status varchar(30) NOT NULL DEFAULT 'pending_payment',
                epay_trade_no varchar(100) DEFAULT NULL,
                reject_reason varchar(500) DEFAULT NULL,
                reviewed_by varchar(100) DEFAULT NULL,
                reviewed_at datetime DEFAULT NULL,
                delay_email_sent_at datetime DEFAULT NULL,
                created_at datetime NOT NULL,
                paid_at datetime DEFAULT NULL,
                PRIMARY KEY (id), UNIQUE KEY order_no (order_no), KEY uid_created (uid, created_at), KEY status_created (status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='配额商城订单'",
            "CREATE TABLE IF NOT EXISTS pre_user_message (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                recipient_uid int(11) unsigned NOT NULL DEFAULT 0,
                recipient_role varchar(20) NOT NULL DEFAULT 'user',
                sender_uid int(11) unsigned NOT NULL DEFAULT 0,
                sender_role varchar(20) NOT NULL DEFAULT 'system',
                title varchar(180) NOT NULL,
                content text NOT NULL,
                reply_to bigint(20) unsigned DEFAULT NULL,
                is_read tinyint(1) NOT NULL DEFAULT 0,
                is_deleted tinyint(1) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                PRIMARY KEY (id), KEY recipient_box (recipient_role, recipient_uid, is_deleted, created_at), KEY reply_to (reply_to)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户站内信'",
        ];
        foreach ($queries as $sql) {
            $db->exec($sql);
        }
    }
}
