<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Core\App;
use RainbowDrive\Core\Settings;
use RainbowDrive\Database\ConnectionInterface;

final class RecycleCronService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function pendingCount(): int
    {
        return intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE lifecycle_status='deleted' AND purge_after IS NOT NULL AND purge_after<=NOW()"));
    }

    public function rotateToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $settings = new Settings($this->db);
        $settings->set('recycle_cron_token', $token);
        return $token;
    }

    public function cronUrl(string $token, string $siteUrl): string
    {
        return rtrim($siteUrl, '/') . '/cron_recycle_purge.php?token=' . rawurlencode($token);
    }
}
