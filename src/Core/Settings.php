<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use Exception;

final class Settings
{
    private static ?array $runtimeCache = null;

    public static function getAllSetting(?object $db = null): array
    {
        if ($db === null && is_array(self::$runtimeCache)) {
            return self::$runtimeCache;
        }

        $DB = self::resolveDb($db);
        $conf = [];

        try {
            $result = $DB->getAll("SELECT * FROM pre_config");
            if (!$result && method_exists($DB, 'error') && $DB->error()) {
                global $dbconfig;
                if (is_array($dbconfig) && !empty($dbconfig['dbname'])) {
                    try {
                        $pdo = new \PDO(
                            "mysql:host={$dbconfig['host']};port={$dbconfig['port']};dbname={$dbconfig['dbname']}",
                            $dbconfig['user'],
                            $dbconfig['pwd']
                        );
                        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                        $stmt = $pdo->query("SELECT * FROM pre_config");
                        $result = $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
                    } catch (Exception $e) {
                        $conf['_error'] = '数据库查询失败: ' . $e->getMessage();
                    }
                }
            }

            if (is_array($result)) {
                foreach ($result as $row) {
                    if (isset($row['k']) && isset($row['v'])) {
                        if ($row['k'] === 'cache') {
                            continue;
                        }
                        $conf[$row['k']] = $row['v'];
                    }
                }
            }
        } catch (Exception $e) {
            $conf['_error'] = '获取配置失败: ' . $e->getMessage();
        }

        if ($db === null) {
            self::$runtimeCache = $conf;
        }
        return $conf;
    }

    public static function saveSetting($k, $v, ?object $db = null)
    {
        $DB = self::resolveDb($db);
        $result = $DB->exec("REPLACE INTO pre_config SET v=:v,k=:k", [':v' => $v, ':k' => $k]);
        if ($result !== false && $db === null && is_array(self::$runtimeCache) && $k !== 'cache') {
            self::$runtimeCache[(string) $k] = $v;
        }
        return $result;
    }

    public static function resetCache(): void
    {
        self::$runtimeCache = null;
    }

    private static function resolveDb(?object $db): object
    {
        if ($db !== null) {
            return $db;
        }
        global $DB;
        return $DB;
    }
}
