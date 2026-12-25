<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Database\Connection;
use RainbowDrive\Message\MessageService;
use RainbowDrive\Update\LegacySchemaBaseline;

return static function (object $db): void {
    $root = dirname(__DIR__, 2);
    if (!defined('APP_BOOTED')) {
        define('APP_BOOTED', true);
    }
    if (!defined('ROOT')) {
        define('ROOT', $root . '/');
    }
    $schemaDb = $db;
    if ($db instanceof \PDO) {
        $config = App::dbConfig();
        if (empty($config['dbname'])) {
            throw new RuntimeException('database_config_missing');
        }
        $schemaDb = new Connection($config);
    }

    $getConfig = static function (string $key) use ($schemaDb): string {
        $value = $schemaDb->getColumn('SELECT v FROM pre_config WHERE k=:k LIMIT 1', [':k' => $key]);
        return ($value === false || $value === null) ? '' : (string) $value;
    };
    $setConfig = static function (string $key, string $value) use ($schemaDb): void {
        $schemaDb->exec('REPLACE INTO pre_config (k, v) VALUES (:k, :v)', [':k' => $key, ':v' => $value]);
    };

    $schemaPatch = (int) $getConfig('schema_patch');
    if ($schemaPatch >= 24) {
        return;
    }

    if ($schemaPatch < 1) {
        foreach ([
            'ALTER TABLE pre_file ADD COLUMN guest_token VARCHAR(32) DEFAULT NULL',
            'CREATE INDEX idx_guest_token ON pre_file (guest_token)',
            "ALTER TABLE pre_user ADD `storage_used` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `lasttime`",
            "ALTER TABLE pre_user ADD `traffic_used` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `storage_used`",
            "ALTER TABLE pre_user ADD `u_storage_quota` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `traffic_used` COMMENT '用户额外存储配额'",
            "ALTER TABLE pre_user ADD `u_traffic_quota` bigint(20) unsigned NOT NULL DEFAULT '0' AFTER `u_storage_quota` COMMENT '用户额外流量配额'",
        ] as $sql) {
            try {
                $schemaDb->exec($sql);
            } catch (Throwable) {
            }
        }
        $setConfig('schema_patch', '1');
    }

    if ($schemaPatch < 2) {
        try {
            $schemaDb->exec('ALTER TABLE pre_user ADD `last_traffic_reset_time` datetime DEFAULT NULL AFTER `u_traffic_quota`');
            $schemaDb->exec('UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL');
        } catch (Throwable) {
        }
        $setConfig('schema_patch', '2');
    }

    if ($schemaPatch < 3) {
        LegacySchemaBaseline::installMarketplace($schemaDb);
        $setConfig('schema_patch', '3');
    }

    if ($schemaPatch < 4) {
        LegacySchemaBaseline::installSocial($schemaDb);
        $existingSocial = $getConfig('social_enabled');
        $setConfig('social_enabled', $existingSocial !== '' ? $existingSocial : (string) App::setting('social_enabled', '0'));
        $setConfig('schema_patch', '4');
    }

    if ($schemaPatch < 5) {
        $schemaDb->exec("CREATE TABLE IF NOT EXISTS pre_user_announcement (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL DEFAULT '',
            content text NOT NULL,
            type tinyint(1) NOT NULL DEFAULT 1,
            status tinyint(1) NOT NULL DEFAULT 1,
            sort int(11) NOT NULL DEFAULT 0,
            start_time datetime DEFAULT NULL,
            end_time datetime DEFAULT NULL,
            create_time datetime NOT NULL,
            update_time datetime NOT NULL,
            PRIMARY KEY (id), KEY status_sort (status,sort)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户中心公告栏'");
        $setConfig('schema_patch', '5');
    }

    if ($schemaPatch < 6) {
        LegacySchemaBaseline::installSocial($schemaDb);
        $setConfig('schema_patch', '6');
    }

    if ($schemaPatch < 7) {
        LegacySchemaBaseline::installFilePayment($schemaDb);
        $setConfig('schema_patch', '7');
    }

    if ($schemaPatch < 8) {
        LegacySchemaBaseline::installFilePayment($schemaDb);
        $setConfig('social_enabled', '0');
        $setConfig('schema_patch', '8');
    }

    if ($schemaPatch < 11) {
        LegacySchemaBaseline::installFileShare($schemaDb);
        $setConfig('schema_patch', '11');
    }

    if ($schemaPatch < 12) {
        LegacySchemaBaseline::installBusiness($schemaDb);
        $setConfig('schema_patch', '12');
    }

    if ($schemaPatch < 13) {
        LegacySchemaBaseline::installFilePayment($schemaDb);
        $setConfig('schema_patch', '13');
    }

    if ($schemaPatch < 14) {
        LegacySchemaBaseline::installFileLifecycle($schemaDb);
        $setConfig('schema_patch', '14');
    }

    if ($schemaPatch < 15) {
        if ($getConfig('recycle_cron_token') === '') {
            $setConfig('recycle_cron_token', bin2hex(random_bytes(32)));
        }
        $setConfig('schema_patch', '15');
    }

    if ($schemaPatch < 16) {
        LegacySchemaBaseline::installBlob($schemaDb);
        $setConfig('schema_patch', '16');
    }

    if ($schemaPatch < 17) {
        LegacySchemaBaseline::installUsageLedger($schemaDb);
        $setConfig('schema_patch', '17');
    }

    if ($schemaPatch < 18) {
        if (!LegacySchemaBaseline::installWebdav($schemaDb)) {
            throw new RuntimeException('webdav_schema_failed');
        }
        $setConfig('schema_patch', '18');
    }

    if ($schemaPatch < 19) {
        $schemaDb->exec('ALTER TABLE pre_file MODIFY normal_share_enabled tinyint(1) NOT NULL DEFAULT 0');
        $setConfig('schema_patch', '19');
    }

    if ($schemaPatch < 20) {
        (new MessageService($schemaDb))->normalizeMessageThreads();
        $setConfig('schema_patch', '20');
    }

    if ($schemaPatch < 21) {
        try {
            $columns = $schemaDb->getAll('SHOW COLUMNS FROM pre_file');
            $exists = [];
            foreach ((array) $columns as $col) {
                if (isset($col['Field'])) {
                    $exists[$col['Field']] = true;
                }
            }
            if (!isset($exists['description'])) {
                $schemaDb->exec('ALTER TABLE pre_file ADD COLUMN description text');
            }
        } catch (Throwable) {
        }
        try {
            $columns = $schemaDb->getAll('SHOW COLUMNS FROM pre_folder');
            $exists = [];
            foreach ((array) $columns as $col) {
                if (isset($col['Field'])) {
                    $exists[$col['Field']] = true;
                }
            }
            if (!isset($exists['share_key'])) {
                $schemaDb->exec('ALTER TABLE pre_folder ADD COLUMN share_key varchar(64) DEFAULT NULL');
            }
            if (!isset($exists['share_need_pwd'])) {
                $schemaDb->exec('ALTER TABLE pre_folder ADD COLUMN share_need_pwd tinyint(1) NOT NULL DEFAULT 0');
            }
            if (!isset($exists['share_pwd'])) {
                $schemaDb->exec('ALTER TABLE pre_folder ADD COLUMN share_pwd varchar(255) DEFAULT NULL');
            }
            if (!isset($exists['share_notice'])) {
                $schemaDb->exec('ALTER TABLE pre_folder ADD COLUMN share_notice text');
            }
        } catch (Throwable) {
        }
        $setConfig('schema_patch', '21');
    }

    if ($schemaPatch < 22) {
        try {
            $schemaDb->exec('UPDATE pre_file SET hide=1 WHERE pay_enabled=1 AND pay_price>0 AND hide=0');
        } catch (Throwable) {
        }
        $setConfig('schema_patch', '22');
    }

    if ($schemaPatch < 23) {
        try {
            $schemaDb->exec("ALTER TABLE pre_file MODIFY direct_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启直链'");
            $schemaDb->exec("ALTER TABLE pre_file MODIFY normal_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启普通分享链接'");
        } catch (Throwable) {
        }
        $setConfig('schema_patch', '23');
    }

    {
        try {
            $columns = $schemaDb->getAll('SHOW COLUMNS FROM pre_user');
            $exists = [];
            foreach ((array) $columns as $col) {
                if (isset($col['Field'])) {
                    $exists[$col['Field']] = true;
                }
            }
            if (!isset($exists['last_traffic_reset_time'])) {
                $schemaDb->exec('ALTER TABLE pre_user ADD `last_traffic_reset_time` datetime DEFAULT NULL AFTER `u_traffic_quota`');
                $schemaDb->exec('UPDATE pre_user SET last_traffic_reset_time = NOW() WHERE last_traffic_reset_time IS NULL');
            }
            if (!isset($exists['ban_until'])) {
                $schemaDb->exec('ALTER TABLE pre_user ADD `ban_until` datetime DEFAULT NULL AFTER `enable`');
            }
        } catch (Throwable) {
        }
        try {
            $schemaDb->exec("CREATE TABLE IF NOT EXISTS `pre_quota_alert_log` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `uid` int(11) unsigned NOT NULL,
                `alert_type` varchar(40) NOT NULL,
                `period_key` varchar(64) NOT NULL,
                `sent_message` tinyint(1) NOT NULL DEFAULT 0,
                `sent_email` tinyint(1) NOT NULL DEFAULT 0,
                `detail` varchar(500) DEFAULT NULL,
                `created_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_uid_type_period` (`uid`, `alert_type`, `period_key`),
                KEY `uid_created` (`uid`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable) {
        }
        if ($getConfig('traffic_quota_reset_interval') === '') {
            $setConfig('traffic_quota_reset_interval', '30');
        }
        $setConfig('schema_patch', '24');
    }
};
