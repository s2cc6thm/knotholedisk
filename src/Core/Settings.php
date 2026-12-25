<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use Exception;
use RainbowDrive\Database\ConnectionInterface;

final class Settings
{
    private ?array $cache = null;

    public function __construct(private ConnectionInterface $db)
    {
    }

    public function all(): array
    {
        if (is_array($this->cache)) {
            return $this->cache;
        }
        $conf = [];
        try {
            $result = $this->db->getAll('SELECT * FROM pre_config');
            if (is_array($result)) {
                foreach ($result as $row) {
                    if (isset($row['k'], $row['v']) && $row['k'] !== 'cache') {
                        $conf[$row['k']] = $row['v'];
                    }
                }
            }
        } catch (Exception $e) {
            $conf['_error'] = '获取配置失败: ' . $e->getMessage();
        }
        $this->cache = $conf;
        return $conf;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function set(string $key, mixed $value): bool
    {
        $result = $this->db->exec('REPLACE INTO pre_config SET v=:v,k=:k', [':v' => $value, ':k' => $key]);
        if ($result !== false && $key !== 'cache') {
            if (is_array($this->cache)) {
                $this->cache[$key] = $value;
            }
            App::setSettingValue($key, $value);
        }
        return $result !== false;
    }

    public function forget(): void
    {
        $this->cache = null;
    }
}
