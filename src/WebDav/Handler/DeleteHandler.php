<?php

declare(strict_types=1);

/* WebDAV DELETE 处理器：按目标类型执行文件或目录的硬删除生命周期流程。 */

namespace RainbowDrive\WebDav\Handler;

use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\Http\Response;
use RainbowDrive\WebDav\WebDavHttp;

final class DeleteHandler
{
    public function __construct(private FileLifecycleService $lifecycle)
    {
    }

    /**
     * @param array<string, mixed> $account
     * @param list<string> $parts
     * @param array{kind: string, row: \RainbowDrive\File\FileRecord|\RainbowDrive\File\FolderRecord}|false $target
     */
    public function handle(array $account, array $parts, array|false $target): Response
    {
        if ($target === false || $parts === []) {
            WebDavHttp::fail(404);
        }
        $uid = intval($account['uid']);
        if ($target['kind'] === 'file') {
            $this->lifecycle->hardDelete(WebDavTargetRow::file($target), 'webdav', $uid, 'file.deleted_by_webdav');
        } else {
            $this->lifecycle->hardDeleteFolder(WebDavTargetRow::folder($target)->folderId, $uid, 'webdav', $uid, 'file.deleted_by_webdav');
        }
        return Response::empty(204);
    }
}
