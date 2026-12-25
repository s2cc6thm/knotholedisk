<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileRecord;

final class FileActionService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function findById(int $id): ?FileRecord
    {
        $row = $this->db->getRow('SELECT * FROM pre_file WHERE id=:id', [':id' => $id]);
        return is_array($row) ? FileRecord::fromRow($row) : null;
    }

    public function findByHash(string $hash): ?FileRecord
    {
        $row = $this->db->getRow('SELECT * FROM pre_file WHERE hash=:hash', [':hash' => $hash]);
        return is_array($row) ? FileRecord::fromRow($row) : null;
    }

    public function findOwnedByHash(string $hash, int $uid): ?FileRecord
    {
        $row = $this->db->getRow(
            'SELECT id FROM pre_file WHERE hash=:hash AND uid=:uid LIMIT 1',
            [':hash' => $hash, ':uid' => $uid]
        );
        return is_array($row) ? FileRecord::fromRow($row) : null;
    }

    public function toggleHide(FileRecord $row): int
    {
        $newHide = $row->hide === 1 ? 0 : 1;
        $this->db->exec(
            'UPDATE pre_file SET hide=:hide WHERE id=:id',
            [':hide' => $newHide, ':id' => $row->id]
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
