<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use RainbowDrive\Database\ConnectionInterface;

final class DbHelper
{
    public static function execAffected(ConnectionInterface $db, string $sql, array $params = []): int|false
    {
        $result = $db->execAffected($sql, $params);
        return $result === false ? false : intval($result);
    }
}
