<?php

declare(strict_types=1);

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Install\InstallSchemaRunner;

return static function (PDO|ConnectionInterface $db): void {
    $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'install.sql';
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('Unable to read installation schema');
    }

    $splitTableDefinition = static function (string $definition): array {
        $parts = [];
        $buffer = '';
        $depth = 0;
        $quote = '';
        $length = strlen($definition);
        for ($i = 0; $i < $length; $i++) {
            $char = $definition[$i];
            if ($quote !== '') {
                $buffer .= $char;
                if ($char === $quote && $definition[$i - 1] !== '\\') {
                    $quote = '';
                }
            } elseif ($char === "'" || $char === '"') {
                $quote = $char;
                $buffer .= $char;
            } elseif ($char === '(') {
                $depth++;
                $buffer .= $char;
            } elseif ($char === ')') {
                $depth--;
                $buffer .= $char;
            } elseif ($char === ',' && $depth === 0) {
                $parts[] = $buffer;
                $buffer = '';
            } else {
                $buffer .= $char;
            }
        }
        if (trim($buffer) !== '') {
            $parts[] = $buffer;
        }
        return $parts;
    };

    $sqliteTable = static function (string $statement) use ($splitTableDefinition): string {
        if (!preg_match('/^CREATE TABLE(?: IF NOT EXISTS)?\s+`?([a-zA-Z0-9_]+)`?\s*\(/i', $statement, $match)) {
            throw new RuntimeException('Invalid table definition');
        }
        $table = $match[1];
        $open = strpos($statement, '(');
        $close = strrpos($statement, ')');
        if ($open === false || $close === false) {
            throw new RuntimeException('Invalid table definition');
        }
        $parts = $splitTableDefinition(substr($statement, $open + 1, $close - $open - 1));
        $columns = [];
        $indexes = [];
        $autoIds = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/^(UNIQUE\s+)?KEY\s+`?([a-zA-Z0-9_]+)`?\s*\((.*)\)$/is', $part, $index)) {
                $indexes[] = 'CREATE ' . ($index[1] !== '' ? 'UNIQUE ' : '') . 'INDEX IF NOT EXISTS `idx_' . $table . '_' . $index[2] . '` ON `' . $table . '` (' . $index[3] . ')';
            } elseif (preg_match('/^PRIMARY KEY\s*\((.*)\)$/is', $part, $primary)) {
                if (!in_array(trim($primary[1], ' `'), $autoIds, true)) {
                    $columns[] = 'PRIMARY KEY (' . $primary[1] . ')';
                }
            } elseif (preg_match('/^`([a-zA-Z0-9_]+)`\s+(.+)$/is', $part, $column)) {
                if (preg_match('/\bAUTO_INCREMENT\b/i', $column[2])) {
                    $columns[] = '`' . $column[1] . '` INTEGER PRIMARY KEY AUTOINCREMENT';
                    $autoIds[] = $column[1];
                    continue;
                }
                $type = preg_replace('/\b(?:bigint|int|tinyint)\s*(?:\(\d+\))?\s*(?:unsigned)?/i', 'INTEGER', $column[2], 1);
                $type = preg_replace('/\bdecimal\s*\(\d+\s*,\s*\d+\)/i', 'NUMERIC', $type);
                $type = preg_replace('/\b(?:varchar|char)\s*\(\d+\)/i', 'TEXT', $type);
                $type = preg_replace('/\bdatetime\b/i', 'TEXT', $type);
                $type = preg_replace('/\bunsigned\b|\bauto_increment\b/i', '', $type);
                $columns[] = '`' . $column[1] . '` ' . trim($type);
            } else {
                throw new RuntimeException('Invalid column definition');
            }
        }
        return 'CREATE TABLE IF NOT EXISTS `' . $table . '` (' . implode(', ', $columns) . ')' . ($indexes === [] ? '' : ';' . implode(';', $indexes));
    };

    $sqlite = $db instanceof PDO && $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    foreach (InstallSchemaRunner::splitSql($source) as $statement) {
        if (!preg_match('/^CREATE TABLE(?: IF NOT EXISTS)?\s+/i', $statement)) {
            continue;
        }
        $sql = $sqlite ? $sqliteTable($statement) : preg_replace('/^CREATE TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $statement, 1);
        if (!is_string($sql) || $sql === '') {
            throw new RuntimeException('Invalid installation schema');
        }
        foreach (explode(';', $sql) as $query) {
            if (trim($query) === '') {
                continue;
            }
            if ($db instanceof PDO) {
                $db->exec($query);
            } elseif ($db->exec($query) === false) {
                throw new RuntimeException((string) ($db->error() ?? 'Schema statement failed'));
            }
        }
    }
};
