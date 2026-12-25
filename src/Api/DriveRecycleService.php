<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileLifecycle;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FolderRepository;

final class DriveRecycleService
{
    public function __construct(
        private DriveContext $ctx,
        private FileRepository $files,
        private FolderRepository $folders,
        private FileLifecycleService $lifecycle
    ) {
    }

    public function recycleList(array $params): array
    {
        $uid = $this->ctx->uid();
        [$page, $limit, $offset] = ApiHelper::pagination($params, 20, 100);
        $total = $this->files->countRecycle($uid);
        $rows = $this->files->listRecycle($uid, $offset, $limit);
        $list = [];
        foreach ($rows as $row) {
            $list[] = $this->ctx->formatFile($row);
        }
        return [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_page' => (int) ceil($total / $limit),
            'list' => $list,
        ];
    }

    public function recycleRestore(array $params): array
    {
        $uid = $this->ctx->uid();
        $fileId = ApiHelper::int($params, 'file_id', 0);
        if ($fileId <= 0) {
            ApiHelper::fail('file_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $file = $this->ctx->deletedFile($fileId);
        $this->ctx->assertStorageRoom(intval($file['size']));
        $folderId = intval($file['folder_id']);
        if ($folderId > 0 && !is_array($this->folders->findById($folderId, $uid))) {
            $folderId = 0;
        }
        if (!$this->lifecycle->restore($file, $folderId, $uid, 'user')) {
            ApiHelper::fail('恢复失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'folder_id' => $folderId, 'lifecycle_status' => FileLifecycle::ACTIVE->value];
    }

    public function recyclePurge(array $params): array
    {
        $uid = $this->ctx->uid();
        $fileId = ApiHelper::int($params, 'file_id', 0);
        if ($fileId <= 0) {
            ApiHelper::fail('file_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $file = $this->ctx->deletedFile($fileId);
        if (!$this->lifecycle->purge($file, $uid, 'user')) {
            ApiHelper::fail('彻底删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'purged' => true];
    }
}
