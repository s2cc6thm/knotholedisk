<?php

declare(strict_types=1);

/* WebDAV MKCOL 处理器：校验父目录与重名冲突后创建集合目录。 */

namespace RainbowDrive\WebDav\Handler;

use RainbowDrive\File\FileNameHelper;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Http\Response;
use RainbowDrive\WebDav\WebDavHttp;
use RainbowDrive\WebDav\WebDavPathResolver;

final class MkcolHandler
{
    public function __construct(
        private WebDavPathResolver $resolver,
        private FolderRepository $folders,
        private FileRepository $files
    ) {
    }

    /**
     * @param array<string, mixed> $account
     * @param list<string> $parts
     */
    public function handle(array $account, array $parts): Response
    {
        if ($parts === []) {
            WebDavHttp::fail(405);
        }
        $name = (string) array_pop($parts);
        if (!FileNameHelper::isValidName($name)) {
            WebDavHttp::fail(400);
        }
        $parent = $this->resolver->resolve(intval($account['uid']), intval($account['root_folder_id']), $parts);
        if ($parent === false || $parent['kind'] !== 'folder') {
            WebDavHttp::fail(409);
        }
        $uid = intval($account['uid']);
        $parentId = WebDavTargetRow::folder($parent)->folderId;
        if ($this->folders->findByName($uid, $parentId, $name) !== null || $this->files->findActiveByName($uid, $parentId, $name) !== null) {
            WebDavHttp::fail(405);
        }
        $this->folders->insert($uid, $parentId, $name);
        return Response::empty(201);
    }
}
