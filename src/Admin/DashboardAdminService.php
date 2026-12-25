<?php

declare(strict_types=1);

/* 后台仪表盘运行环境摘要与文件/用户统计查询服务。 */

namespace RainbowDrive\Admin;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Support\Http;

final class DashboardAdminService
{
    public function __construct(
        private ConnectionInterface $db,
        private string $requestDate,
        private string $serverSoftware = ''
    ) {
    }

    /**
     * @return array<string, mixed>
     */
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

    /**
     * @return array{count1: int, count2: int, count3: int, count4: int}
     */
    public function counts(): array
    {
        $today = date('Y-m-d') . ' 00:00:00';
        $lastDay = date('Y-m-d', strtotime('-1 day')) . ' 00:00:00';
        return [
            'count1' => intval($this->db->getColumn('SELECT count(*) from pre_file')),
            'count2' => intval($this->db->getColumn('SELECT count(*) from pre_file WHERE addtime>=:thtime', [':thtime' => $today])),
            'count3' => intval($this->db->getColumn('SELECT count(*) from pre_file WHERE addtime>=:lastday AND addtime<:thtime', [':lastday' => $lastDay, ':thtime' => $today])),
            'count4' => intval($this->db->getColumn('SELECT count(*) from pre_user')),
        ];
    }
}
