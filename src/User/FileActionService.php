<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Database\ConnectionInterface;

final class FileActionService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findById(int $id): array|false
    {
        return $this->db->getRow('SELECT * FROM pre_file WHERE id=:id', [':id' => $id]);
    }

    public function findByHash(string $hash): array|false
    {
        return $this->db->getRow('SELECT * FROM pre_file WHERE hash=:hash', [':hash' => $hash]);
    }

    public function findOwnedByHash(string $hash, int $uid): array|false
    {
        return $this->db->getRow(
            'SELECT id FROM pre_file WHERE hash=:hash AND uid=:uid LIMIT 1',
            [':hash' => $hash, ':uid' => $uid]
        );
    }

    public function toggleHide(array $row): int
    {
        $newHide = intval($row['hide'] ?? 0) === 1 ? 0 : 1;
        $this->db->exec(
            'UPDATE pre_file SET hide=:hide WHERE id=:id',
            [':hide' => $newHide, ':id' => intval($row['id'] ?? 0)]
        );
        return $newHide;
    }

    public function setPrice(int $fileId, float $price): bool
    {
        $enabled = $price > 0 ? 1 : 0;
        return $this->db->exec(
            'UPDATE pre_file SET pay_enabled=:enabled,pay_price=:price,hide=:hide WHERE id=:id',
            [':enabled' => $enabled, ':price' => $price, ':hide' => $enabled, ':id' => $fileId]
        ) !== false;
    }
}
