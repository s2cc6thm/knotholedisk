<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

final class DriveRecycleService
{
    public function __construct(private DriveContext $ctx)
    {
    }

    public function recycleList(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $total = intval($db->getColumn("SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND lifecycle_status='deleted'", [':uid' => $uid]));
        $rows = $db->getAll("SELECT * FROM pre_file WHERE uid=:uid AND lifecycle_status='deleted' ORDER BY deleted_at DESC, id DESC LIMIT {$offset},{$limit}", [':uid' => $uid]);
        $list = [];
        foreach ((array) $rows as $row) {
            $list[] = $this->ctx->formatFile($row);
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int) ceil($total / $limit), 'list' => $list];
    }

    public function recycleRestore(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->deletedFile($fileId);
        $this->ctx->assertStorageRoom(intval($file['size']));
        $folderId = intval($file['folder_id']);
        if ($folderId > 0) {
            $folder = $db->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $folderId, ':uid' => $uid]);
            if (!$folder) {
                $folderId = 0;
            }
        }
        $ok = $db->exec(
            "UPDATE pre_file SET lifecycle_status='active', deleted_at=NULL, purge_after=NULL, folder_id=:fid WHERE id=:id AND uid=:uid AND lifecycle_status='deleted'",
            [':fid' => $folderId, ':id' => $fileId, ':uid' => $uid]
        );
        if ($ok === false) {
            cloud_api_fail('恢复失败', -9);
        }
        $db->exec("UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid", [':size' => intval($file['size']), ':uid' => $uid]);
        if (function_exists('business_log_event')) {
            business_log_event('file', $fileId, 'file.restored', ['hash' => $file['hash'], 'size' => intval($file['size'])], 'user', $uid);
        }
        return ['file_id' => $fileId, 'folder_id' => $folderId, 'lifecycle_status' => 'active'];
    }

    public function recyclePurge(array $params): array
    {
        $db = $this->ctx->db();
        $uid = $this->ctx->uid();
        $fileId = cloud_api_int($params, 'file_id', 0);
        if ($fileId <= 0) {
            cloud_api_fail('file_id 不能为空', -2);
        }
        $file = $this->ctx->deletedFile($fileId);
        $ok = $db->exec("DELETE FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='deleted'", [':id' => $fileId, ':uid' => $uid]);
        if ($ok === false) {
            cloud_api_fail('彻底删除失败', -9);
        }
        if (function_exists('blob_delete_physical_if_unreferenced')) {
            blob_delete_physical_if_unreferenced((string) $file['hash']);
        }
        if (function_exists('business_log_event')) {
            business_log_event('file', $fileId, 'file.purged', ['hash' => $file['hash'], 'size' => intval($file['size'])], 'user', $uid);
        }
        return ['file_id' => $fileId, 'purged' => true];
    }
}
