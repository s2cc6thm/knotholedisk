<?php

declare(strict_types=1);

namespace KnotholeDisk\WebDav\Handler;

use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\Http\Response;
use KnotholeDisk\WebDav\WebDavHttp;

final class DeleteHandler
{
    public function __construct(private FileLifecycleService $lifecycle)
    {
    }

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
