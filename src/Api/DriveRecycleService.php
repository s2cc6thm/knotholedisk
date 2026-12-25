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
    private FileRepository $files;
    private FolderRepository $folders;
    private FileLifecycleService $lifecycle;

    public function __construct(private DriveContext $ctx)
    {
        $this->files = $ctx->files;
        $this->folders = $ctx->folders;
        $this->lifecycle = $ctx->lifecycle;
    }

    public function recycleList(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        [$page, $limit, $offset] = $params->pagination(20, 100);
        $total = $this->files->countRecycle($uid);
        $rows = $this->files->listRecycle($uid, $offset, $limit);
        $list = [];
        foreach ($rows as $row) {
            $list[] = $this->ctx->formatter->formatFile($row);
        }
        return [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_page' => (int) ceil($total / $limit),
            'list' => $list,
        ];
    }

    public function recycleRestore(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $fileId = $params->int('file_id', 0);
        if ($fileId <= 0) {
            ApiHelper::fail('file_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $file = $this->ctx->access->deletedFile($fileId);
        $this->ctx->storage->assertRoom($file->size);
        $folderId = $file->folderId;
        if ($folderId > 0 && $this->folders->findById($folderId, $uid) === null) {
            $folderId = 0;
        }
        if (!$this->lifecycle->restore($file, $folderId, $uid, 'user')) {
            ApiHelper::fail('恢复失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'folder_id' => $folderId, 'lifecycle_status' => FileLifecycle::ACTIVE->value];
    }

    public function recyclePurge(ApiInput $params): array
    {
        $uid = $this->ctx->uid();
        $fileId = $params->int('file_id', 0);
        if ($fileId <= 0) {
            ApiHelper::fail('file_id 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $file = $this->ctx->access->deletedFile($fileId);
        if (!$this->lifecycle->purge($file, $uid, 'user')) {
            ApiHelper::fail('彻底删除失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['file_id' => $fileId, 'purged' => true];
    }
}
