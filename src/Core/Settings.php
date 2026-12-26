<?php

declare(strict_types=1);

namespace KnotholeDisk\Core;

use Exception;
use KnotholeDisk\Database\ConnectionInterface;
use Closure;

final class Settings
{
    private ?array $cache = null;

    public function __construct(private ConnectionInterface $db, private ?Closure $onChange = null)
    {
    }

    public function all(): array
    {
        if (is_array($this->cache)) {
            return $this->cache;
        }
        $conf = [];
        try {
            $result = $this->db->getAll('SELECT * FROM kd_config');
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
        $result = $this->db->exec('REPLACE INTO kd_config SET v=:v,k=:k', [':v' => $value, ':k' => $key]);
        if ($result !== false && $key !== 'cache') {
            if (is_array($this->cache)) {
                $this->cache[$key] = $value;
            }
            $this->onChange?->__invoke($key, $value);
        }
        return $result !== false;
    }

}
