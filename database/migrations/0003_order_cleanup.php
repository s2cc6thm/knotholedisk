<?php

declare(strict_types=1);

use RainbowDrive\Database\ConnectionInterface;

return static function (\PDO|ConnectionInterface $db): void {
    $sqlite = false;
    if ($db instanceof \PDO) {
        $driver = (string) $db->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sqlite = true;
            $db->exec("CREATE TABLE IF NOT EXISTS pre_order_cleanup_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                category VARCHAR(24) NOT NULL,
                order_id INTEGER NOT NULL,
                order_uid INTEGER NOT NULL DEFAULT 0,
                order_status VARCHAR(30) NOT NULL,
                order_summary VARCHAR(500) NOT NULL,
                reminded_at VARCHAR(32) NOT NULL,
                cleaned_at VARCHAR(32) DEFAULT NULL,
                retention_reason VARCHAR(500) DEFAULT NULL,
                UNIQUE (category, order_id)
            )");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS pre_order_cleanup_log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            category varchar(24) NOT NULL,
            order_id bigint(20) unsigned NOT NULL,
            order_uid int(11) unsigned NOT NULL DEFAULT 0,
            order_status varchar(30) NOT NULL,
            order_summary varchar(500) NOT NULL,
            reminded_at datetime NOT NULL,
            cleaned_at datetime DEFAULT NULL,
            retention_reason varchar(500) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY category_order (category, order_id),
            KEY reminded_at (reminded_at),
            KEY order_uid (order_uid)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单到期提醒与清理记录'");
        }
    } else {
        $db->exec("CREATE TABLE IF NOT EXISTS pre_order_cleanup_log (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        category varchar(24) NOT NULL,
        order_id bigint(20) unsigned NOT NULL,
        order_uid int(11) unsigned NOT NULL DEFAULT 0,
        order_status varchar(30) NOT NULL,
        order_summary varchar(500) NOT NULL,
        reminded_at datetime NOT NULL,
        cleaned_at datetime DEFAULT NULL,
        retention_reason varchar(500) DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY category_order (category, order_id),
        KEY reminded_at (reminded_at),
        KEY order_uid (order_uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单到期提醒与清理记录'");
    }
    if ($db instanceof \PDO && $sqlite) {
        $statement = $db->query('PRAGMA table_info(pre_order_cleanup_log)');
        $rows = $statement ? $statement->fetchAll(\PDO::FETCH_ASSOC) : [];
        $existing = array_column($rows, 'name');
    } elseif ($db instanceof \PDO) {
        $statement = $db->query('SHOW COLUMNS FROM pre_order_cleanup_log');
        $rows = $statement ? $statement->fetchAll(\PDO::FETCH_ASSOC) : [];
        $existing = array_column($rows, 'Field');
    } else {
        $rows = $db->getAll('SHOW COLUMNS FROM pre_order_cleanup_log');
        $existing = is_array($rows) ? array_column($rows, 'Field') : [];
    }
    $columns = $sqlite
        ? [
            'category' => "VARCHAR(24) NOT NULL DEFAULT ''",
            'order_id' => 'INTEGER NOT NULL DEFAULT 0',
            'order_uid' => 'INTEGER NOT NULL DEFAULT 0',
            'order_status' => "VARCHAR(30) NOT NULL DEFAULT ''",
            'order_summary' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'reminded_at' => "VARCHAR(32) NOT NULL DEFAULT ''",
            'cleaned_at' => 'VARCHAR(32) DEFAULT NULL',
            'retention_reason' => 'VARCHAR(500) DEFAULT NULL',
        ]
        : [
            'category' => "varchar(24) NOT NULL DEFAULT ''",
            'order_id' => 'bigint(20) unsigned NOT NULL DEFAULT 0',
            'order_uid' => 'int(11) unsigned NOT NULL DEFAULT 0',
            'order_status' => "varchar(30) NOT NULL DEFAULT ''",
            'order_summary' => "varchar(500) NOT NULL DEFAULT ''",
            'reminded_at' => "datetime NOT NULL DEFAULT '1970-01-01 00:00:00'",
            'cleaned_at' => 'datetime DEFAULT NULL',
            'retention_reason' => 'varchar(500) DEFAULT NULL',
        ];
    foreach ($columns as $name => $definition) {
        if (!in_array($name, $existing, true)) {
            $db->exec('ALTER TABLE pre_order_cleanup_log ADD COLUMN ' . $name . ' ' . $definition);
        }
    }
    if ($sqlite) {
        $db->exec('CREATE INDEX IF NOT EXISTS idx_order_cleanup_reminded ON pre_order_cleanup_log (reminded_at)');
    }
};
