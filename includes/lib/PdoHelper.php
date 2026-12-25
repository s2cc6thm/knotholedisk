<?php
namespace lib;

class PdoHelper
{
    private $sqlPrefix = "pre_";
    private $db;
    private $fetchStyle = \PDO::FETCH_ASSOC;
    private $prefix;
    private $errorInfo;
    private int $lastRowCount = 0;

    public function __construct($dbconfig)
    {
        try {
            $this->db = new \PDO("mysql:host={$dbconfig['host']};dbname={$dbconfig['dbname']};port={$dbconfig['port']}", $dbconfig['user'], $dbconfig['pwd']);
        } catch (\Exception $e) {
            if (class_exists('\\RainbowDrive\\Core\\Logger')) {
                \RainbowDrive\Core\Logger::critical('Database connection failed: ' . $e->getMessage());
            }
            if (function_exists('render_status_page')) {
                render_status_page([
                    'code' => 503,
                    'badge' => '503',
                    'tone' => 'danger',
                    'icon' => 'fa-database',
                    'title' => '数据库连接失败',
                    'message' => '当前无法连接数据库服务，请检查数据库状态或配置文件后重试。',
                    'actions' => [
                        ['label' => '重新加载', 'href' => 'javascript:location.reload()', 'icon' => 'fa-refresh', 'variant' => 'primary'],
                    ],
                ]);
            }
            exit('数据库连接失败');
        }
        $debug = defined('APP_DEBUG') && APP_DEBUG;
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, $debug ? \PDO::ERRMODE_EXCEPTION : \PDO::ERRMODE_SILENT);
        $this->db->exec("set sql_mode = ''");
        $this->db->exec("set names utf8mb4");
    }

    private function dealPrefix($_sql)
    {
        return $_sql;
    }

    private function _where($conditions)
    {
        $result = ["_where" => " ", "_bindParams" => []];
        if (is_array($conditions) && !empty($conditions)) {
            $join = [];
            $sql = null;
            if (isset($conditions[0]) && $sql = $conditions[0]) {
                unset($conditions[0]);
            }
            foreach ($conditions as $key => $condition) {
                if (substr($key, 0, 1) !== ":") {
                    unset($conditions[$key]);
                    $conditions[":" . $key] = $condition;
                }
                $join[] = "`{$key}` = :{$key}";
            }
            if (!$sql) {
                $sql = implode(" AND ", $join);
            }
            $result["_where"] = " WHERE " . $sql;
            $result["_bindParams"] = $conditions;
        } elseif (!empty($conditions)) {
            $result["_where"] = " WHERE " . $conditions;
        }
        return $result;
    }

    public function insert($table, $data)
    {
        $values = [];
        $keys = [];
        $marks = [];
        foreach ($data as $key => $value) {
            $keys[] = "`{$key}`";
            if (in_array($value, ['NOW()', 'CURDATE()', 'CURTIME()'], true)) {
                $marks[] = $value;
            } elseif ($value === '') {
                $marks[] = 'NULL';
            } else {
                $values[":" . $key] = $value;
                $marks[] = ":" . $key;
            }
        }
        $result = $this->exec("INSERT INTO pre_" . $table . " (" . implode(', ', $keys) . ") VALUES (" . implode(', ', $marks) . ")", $values);
        return $result ? $this->lastInsertId() : false;
    }

    public function update($table, $data, $where)
    {
        if (is_array($data) && !empty($data)) {
            $values = [];
            $set = [];
            foreach ($data as $key => $value) {
                if (in_array($value, ['NOW()', 'CURDATE()', 'CURTIME()'], true)) {
                    $set[] = "`{$key}` = " . $value;
                } elseif ($value === '') {
                    $set[] = "`{$key}` = NULL";
                } else {
                    $values[":M_UPDATE_" . $key] = $value;
                    $set[] = "`{$key}` = :M_UPDATE_" . $key;
                }
            }
            $update = implode(', ', $set);
        } elseif (!empty($data)) {
            $update = $data;
            $values = [];
        } else {
            return false;
        }
        $conditions = $this->_where($where);
        return $this->exec("UPDATE pre_" . $table . " SET " . $update . $conditions["_where"], $conditions["_bindParams"] + $values);
    }

    public function delete($table, $where)
    {
        $conditions = $this->_where($where);
        return $this->exec("DELETE FROM pre_" . $table . $conditions["_where"], $conditions["_bindParams"]);
    }

    public function exec($_sql, $_array = null)
    {
        $_sql = $this->dealPrefix($_sql);
        $this->lastRowCount = 0;
        if (is_array($_array)) {
            $stmt = $this->db->prepare($_sql);
            if (!$stmt) {
                $this->errorInfo = $this->db->errorInfo();
                return false;
            }
            if ($stmt->execute($_array)) {
                $this->lastRowCount = $stmt->rowCount();
                return true;
            }
            $this->errorInfo = $stmt->errorInfo();
            $this->logError($_sql);
            return false;
        }
        $result = $this->db->exec($_sql);
        if ($result !== false) {
            $this->lastRowCount = (int) $result;
            return $result;
        }
        $this->errorInfo = $this->db->errorInfo();
        $this->logError($_sql);
        return false;
    }

    public function execAffected($_sql, $_array = null)
    {
        $result = $this->exec($_sql, $_array);
        if ($result === false) {
            return false;
        }
        return $this->lastRowCount;
    }

    public function rowCount(): int
    {
        return $this->lastRowCount;
    }

    public function query($_sql, $_array = null)
    {
        $_sql = $this->dealPrefix($_sql);
        if (is_array($_array)) {
            $stmt = $this->db->prepare($_sql);
            if (!$stmt) {
                $this->errorInfo = $this->db->errorInfo();
                return false;
            }
            if ($stmt->execute($_array)) {
                return $stmt;
            }
            $this->errorInfo = $stmt->errorInfo();
            $this->logError($_sql);
            return false;
        }
        $stmt = $this->db->query($_sql);
        if ($stmt) {
            return $stmt;
        }
        $this->errorInfo = $this->db->errorInfo();
        $this->logError($_sql);
        return false;
    }

    private function logError($sql)
    {
        if (!class_exists('\\RainbowDrive\\Core\\Logger')) {
            return;
        }
        $message = $this->errorInfo ? ('[' . ($this->errorInfo[1] ?? '') . ']' . ($this->errorInfo[2] ?? '')) : 'database_error';
        \RainbowDrive\Core\Logger::error($message, ['sql' => substr((string) $sql, 0, 300)]);
    }

    public function getRow($_sql, $_array = null)
    {
        $stmt = $this->query($_sql, $_array);
        return $stmt ? $stmt->fetch($this->fetchStyle) : false;
    }

    public function getAll($_sql, $_array = null)
    {
        $stmt = $this->query($_sql, $_array);
        return $stmt ? $stmt->fetchAll($this->fetchStyle) : false;
    }

    public function getColumn($_sql, $_array = null)
    {
        $stmt = $this->query($_sql, $_array);
        return $stmt ? $stmt->fetchColumn() : false;
    }

    public function lastInsertId()
    {
        return $this->db->lastInsertId();
    }

    public function error()
    {
        return $this->errorInfo ? '[' . $this->errorInfo[1] . ']' . $this->errorInfo[2] : null;
    }

    public function beginTransaction()
    {
        return $this->db->beginTransaction();
    }

    public function commit()
    {
        return $this->db->commit();
    }

    public function rollBack()
    {
        return $this->db->rollBack();
    }

    public function __get($name)
    {
        return $this->$name;
    }

    public function __destruct()
    {
        $this->db = null;
    }
}
