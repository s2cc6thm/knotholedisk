<?php

declare(strict_types=1);

use RainbowDrive\Database\ConnectionInterface;

return static function (PDO|ConnectionInterface $db): void {
    if ($db instanceof PDO) {
        $driver = (string) $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $columns = $db->query('PRAGMA table_info(pre_file)');
            $rows = $columns === false ? [] : $columns->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                if (($row['name'] ?? null) === 'sort') {
                    return;
                }
            }
            $db->exec('ALTER TABLE pre_file ADD COLUMN sort INTEGER NOT NULL DEFAULT 0');
            return;
        }
        $columns = $db->query('SHOW COLUMNS FROM pre_file');
        $rows = $columns === false ? [] : $columns->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (($row['Field'] ?? null) === 'sort') {
                return;
            }
        }
        $db->exec("ALTER TABLE pre_file ADD COLUMN sort int(11) NOT NULL DEFAULT '0'");
        return;
    }

    $columns = $db->getAll('SHOW COLUMNS FROM pre_file');
    foreach (is_array($columns) ? $columns : [] as $column) {
        if (($column['Field'] ?? null) === 'sort') {
            return;
        }
    }
    $db->exec("ALTER TABLE pre_file ADD COLUMN sort int(11) NOT NULL DEFAULT '0'");
};
