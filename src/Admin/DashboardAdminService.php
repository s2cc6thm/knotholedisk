<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Support\Http;

final class DashboardAdminService
{
    public function __construct(
        private ConnectionInterface $db,
        private string $requestDate,
        private string $serverSoftware = ''
    ) {
    }

    public function summary(): array
    {
        $hour = (int) date('G');
        if ($hour < 5) {
            $greeting = '凌晨好';
        } elseif ($hour < 9) {
            $greeting = '早上好';
        } elseif ($hour < 12) {
            $greeting = '上午好';
        } elseif ($hour < 14) {
            $greeting = '中午好';
        } elseif ($hour < 18) {
            $greeting = '下午好';
        } else {
            $greeting = '晚上好';
        }
        $mysqlVersion = $this->db->getColumn('SELECT VERSION()');
        return [
            'greeting' => $greeting,
            'mysqlVersion' => is_scalar($mysqlVersion) ? (string) $mysqlVersion : '',
            'phpVersion' => phpversion(),
            'serverSoftware' => $this->serverSoftware,
            'serverTime' => $this->requestDate,
            'postMaxSize' => (string) ini_get('post_max_size'),
            'uploadMaxSize' => (string) ini_get('upload_max_filesize'),
            'threadSafeLabel' => ini_get('safe_mode') ? '线程安全' : '非线程安全',
            'appVersion' => defined('APP_VERSION') ? (string) APP_VERSION : '',
            'versionCode' => defined('VERSION_CODE') ? (int) VERSION_CODE : 0,
            'today' => date('Y-m-d'),
            'now' => date('H:i'),
            'isHttps' => Http::isHttps(),
        ];
    }

    public function counts(): array
    {
        $today = date('Y-m-d') . ' 00:00:00';
        $lastDay = date('Y-m-d', strtotime('-1 day')) . ' 00:00:00';
        $fileRow = $this->db->getRow(
            'SELECT COUNT(*) AS total_count, COALESCE(SUM(CASE WHEN addtime>=:thtime THEN 1 ELSE 0 END), 0) AS today_count, COALESCE(SUM(CASE WHEN addtime>=:lastday AND addtime<:thtime THEN 1 ELSE 0 END), 0) AS previous_count FROM kd_file',
            [':thtime' => $today, ':lastday' => $lastDay]
        );
        $files = is_array($fileRow) ? $fileRow : [];
        return [
            'count1' => intval($files['total_count'] ?? 0),
            'count2' => intval($files['today_count'] ?? 0),
            'count3' => intval($files['previous_count'] ?? 0),
            'count4' => intval($this->db->getColumn('SELECT count(*) from kd_user')),
        ];
    }
}
