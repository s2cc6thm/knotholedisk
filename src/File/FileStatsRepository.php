<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Database\ConnectionInterface;

final class FileStatsRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function publicSummary(): array
    {
        return [
            'hosted_files' => max(0, (int) $this->db->getColumn('SELECT COUNT(*) FROM pre_file')),
            'download_count' => max(0, (int) $this->db->getColumn('SELECT COALESCE(SUM(`count`),0) FROM pre_file')),
            'registered_users' => max(0, (int) $this->db->getColumn('SELECT COUNT(*) FROM pre_user')),
        ];
    }
}
