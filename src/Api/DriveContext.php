<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\Support\Http;
use RainbowDrive\User\QuotaService;
use Throwable;

final class DriveContext
{
    private object $db;
    private int $uid;
    private array $conf;
    private ?array $userrow;
    private string $base;

    public function __construct(object $db, int $uid, array $conf, ?array $userrow = null)
    {
        $this->db = $db;
        $this->uid = $uid;
        $this->conf = $conf;
        $this->userrow = $userrow;
        $this->base = function_exists('marketplace_base_url')
            ? (string) marketplace_base_url()
            : (Http::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . '/';
    }

    public function db(): object
    {
        return $this->db;
    }

    public function uid(): int
    {
        return $this->uid;
    }

    public function conf(): array
    {
        return $this->conf;
    }

    public function userrow(): ?array
    {
        return $this->userrow;
    }

    public function base(): string
    {
        return $this->base;
    }

    public function validateName(string $name, string $label = '名称'): string
    {
        $name = trim($name);
        if ($name === '') {
            cloud_api_fail($label . '不能为空', -2);
        }
        if (preg_match('/[\\\\\/:*?"<>|]/', $name) || preg_match('/[\x00-\x1F]/', $name)) {
            cloud_api_fail($label . '包含非法字符', -2);
        }
        if (mb_strlen($name, 'UTF-8') > 200) {
            cloud_api_fail($label . '过长', -2);
        }
        return $name;
    }

    public function clientIp(): string
    {
        global $clientip;
        if (!empty($clientip)) {
            return (string) $clientip;
        }
        return Http::realIp();
    }

    public function logAction(string $action, string $details): void
    {
        try {
            $this->db->insert('log', [
                'uid' => $this->uid,
                'action' => $action,
                'details' => $details,
                'ip' => $this->clientIp(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
        }
    }

    public function formatFile(array $row): array
    {
        $base = $this->base;
        $type = (string) ($row['type'] ?? '');
        $hash = (string) ($row['hash'] ?? '');
        $shareKey = (string) ($row['share_key'] ?? '');
        $direct = array_key_exists('direct_share_enabled', $row) ? intval($row['direct_share_enabled']) : 0;
        $normal = array_key_exists('normal_share_enabled', $row) ? intval($row['normal_share_enabled']) : 0;
        $expiresAt = !empty($row['share_expires_at']) ? (string) $row['share_expires_at'] : null;
        $expired = $expiresAt !== null && strtotime($expiresAt) <= time();
        $shareLink = ($shareKey !== '' && $normal === 1 && !$expired) ? $base . 'share.php?key=' . rawurlencode($shareKey) : null;
        $item = [
            'id' => intval($row['id'] ?? 0),
            'file_id' => intval($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'type' => $type,
            'size' => intval($row['size'] ?? 0),
            'size_formatted' => FileFormatter::sizeFormat(intval($row['size'] ?? 0)),
            'hash' => $hash,
            'folder_id' => intval($row['folder_id'] ?? 0),
            'hide' => intval($row['hide'] ?? 0),
            'block' => intval($row['block'] ?? 0),
            'addtime' => $row['addtime'] ?? null,
            'lasttime' => $row['lasttime'] ?? null,
            'download_count' => intval($row['count'] ?? 0),
            'has_password' => !empty($row['pwd']),
            'description' => (string) ($row['description'] ?? ''),
            'pay_enabled' => intval($row['pay_enabled'] ?? 0),
            'pay_price' => round((float) ($row['pay_price'] ?? 0), 2),
            'share_type' => intval($row['share_type'] ?? 0),
            'share_key' => $shareKey !== '' ? $shareKey : null,
            'share_notice' => (string) ($row['share_notice'] ?? ''),
            'direct_share_enabled' => $direct,
            'normal_share_enabled' => $normal,
            'share_expires_at' => $expiresAt,
            'share_expired' => $expired,
            'share_count' => intval($row['share_count'] ?? 0),
            'share_link' => $shareLink,
            'direct_link' => $base . 'file.php?hash=' . rawurlencode($hash),
            'download_url' => $base . 'down.php?hash=' . rawurlencode($hash),
            'view_url' => FileFormatter::isView($type, $this->conf) ? $base . 'view.php?hash=' . rawurlencode($hash) . '.' . rawurlencode($type) : null,
        ];
        if (array_key_exists('lifecycle_status', $row)) {
            $item['lifecycle_status'] = (string) $row['lifecycle_status'];
        }
        if (array_key_exists('deleted_at', $row)) {
            $item['deleted_at'] = $row['deleted_at'];
        }
        if (array_key_exists('purge_after', $row)) {
            $item['purge_after'] = $row['purge_after'];
        }
        return $item;
    }

    public function formatFolder(array $row, bool $withShareSecret = false): array
    {
        $shareKey = (string) ($row['share_key'] ?? '');
        $item = [
            'id' => intval($row['folder_id'] ?? 0),
            'folder_id' => intval($row['folder_id'] ?? 0),
            'parent_id' => intval($row['parent_id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'sort' => intval($row['sort'] ?? 0),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
            'share_key' => $shareKey !== '' ? $shareKey : null,
            'share_need_pwd' => intval($row['share_need_pwd'] ?? 0),
            'share_notice' => (string) ($row['share_notice'] ?? ''),
            'share_link' => $shareKey !== '' ? $this->base . 'folder.php?key=' . rawurlencode($shareKey) : null,
        ];
        if ($withShareSecret) {
            $item['share_pwd'] = (string) ($row['share_pwd'] ?? '');
        }
        return $item;
    }

    public function assertFolder(int $folderId): void
    {
        if ($folderId <= 0) {
            return;
        }
        $row = $this->db->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $folderId, ':uid' => $this->uid]);
        if (!$row) {
            cloud_api_fail('目标文件夹不存在或无权限', -6);
        }
    }

    public function folderRow(int $folderId): array
    {
        $row = $this->db->getRow("SELECT * FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $folderId, ':uid' => $this->uid]);
        if (!$row) {
            cloud_api_fail('文件夹不存在或无权限', -6);
        }
        return $row;
    }

    public function activeFile(int $fileId): array
    {
        $row = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='active' LIMIT 1", [':id' => $fileId, ':uid' => $this->uid]);
        if (!$row) {
            cloud_api_fail('文件不存在或无权限', -6);
        }
        return $row;
    }

    public function deletedFile(int $fileId): array
    {
        $row = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='deleted' LIMIT 1", [':id' => $fileId, ':uid' => $this->uid]);
        if (!$row) {
            cloud_api_fail('回收站中不存在该文件', -6);
        }
        return $row;
    }

    public function uniqueFileName(int $folderId, string $name, int $excludeId = 0): string
    {
        $fileHelper = new \lib\File($this->db);
        return $fileHelper->getUniqueName($this->uid, $folderId, $name, $excludeId);
    }

    public function uniqueFolderName(int $parentId, string $name, int $excludeId = 0): string
    {
        $newName = $name;
        $i = 1;
        while (true) {
            $sql = "SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name";
            $params = [':uid' => $this->uid, ':pid' => $parentId, ':name' => $newName];
            if ($excludeId > 0) {
                $sql .= " AND folder_id!=:id";
                $params[':id'] = $excludeId;
            }
            if (!$this->db->getRow($sql, $params)) {
                break;
            }
            $newName = $name . '(' . $i . ')';
            $i++;
            if ($i > 100) {
                break;
            }
        }
        return $newName;
    }

    public function storageInfo(): array
    {
        $res = QuotaService::getUserResourceInfo($this->uid, $this->db, $this->conf);
        if (!is_array($res)) {
            cloud_api_fail('用户不存在', -6);
        }
        return $res;
    }

    public function assertStorageRoom(int $addBytes): void
    {
        $res = $this->storageInfo();
        $total = intval($res['storage_total'] ?? 0);
        $used = intval($res['storage_used'] ?? 0);
        if ($total > 0 && $used + $addBytes > $total) {
            cloud_api_fail('存储空间不足', -8);
        }
    }

    public function insertActiveFile(int $folderId, string $name, string $type, int $size, string $hash, int $hide = 0, ?string $pwd = null, bool $chargeStorage = true): int
    {
        $sql = "INSERT INTO pre_file (name,type,size,hash,addtime,ip,hide,pwd,uid,folder_id,lifecycle_status,direct_share_enabled,normal_share_enabled) VALUES (:name,:type,:size,:hash,NOW(),:ip,:hide,:pwd,:uid,:folder_id,'active',0,0)";
        $ok = $this->db->exec($sql, [
            ':name' => $name,
            ':type' => $type,
            ':size' => $size,
            ':hash' => $hash,
            ':ip' => $this->clientIp(),
            ':hide' => $hide ? 1 : 0,
            ':pwd' => ($pwd === null || $pwd === '') ? null : $pwd,
            ':uid' => $this->uid,
            ':folder_id' => $folderId,
        ]);
        if ($ok === false) {
            cloud_api_fail('文件记录创建失败', -9);
        }
        $id = intval($this->db->lastInsertId());
        if ($chargeStorage) {
            $this->db->exec("UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid", [':size' => $size, ':uid' => $this->uid]);
            QuotaService::checkAndSendQuotaAlert($this->uid, 'storage', $this->db, $this->conf);
        }
        return $id;
    }

    public function applyContentReview(int $fileId, string $hash, string $ext, bool $bypass = false): void
    {
        $typeImage = explode('|', (string) ($this->conf['type_image'] ?? ''));
        $typeVideo = explode('|', (string) ($this->conf['type_video'] ?? ''));
        if (!$bypass && intval($this->conf['green_check'] ?? 0) > 0 && in_array($ext, $typeImage, true)) {
            if (FileDelivery::checkImage($hash, $ext)) {
                $this->db->exec("UPDATE pre_file SET block=1 WHERE id=:id", [':id' => $fileId]);
            }
        }
        if (!$bypass && intval($this->conf['videoreview'] ?? 0) === 1 && in_array($ext, $typeVideo, true)) {
            $this->db->exec("UPDATE pre_file SET block=2 WHERE id=:id", [':id' => $fileId]);
        }
    }

    public function softDeleteRow(array $file): bool
    {
        return (new FileLifecycleService($this->db))->softDelete($file, $this->uid, 'user');
    }

    public function newShareKey(): string
    {
        return substr(md5(uniqid((string) $this->uid, true) . random_int(1, 999999)), 0, 16);
    }

    public function folderPath(int $folderId): array
    {
        $path = [];
        $current = $folderId;
        $guard = 0;
        while ($current > 0 && $guard < 100) {
            $row = $this->db->getRow("SELECT folder_id,parent_id,name FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $current, ':uid' => $this->uid]);
            if (!$row) {
                break;
            }
            array_unshift($path, ['folder_id' => intval($row['folder_id']), 'parent_id' => intval($row['parent_id']), 'name' => (string) $row['name']]);
            $current = intval($row['parent_id']);
            $guard++;
        }
        return $path;
    }
}
