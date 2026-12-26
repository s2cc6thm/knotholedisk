<?php

declare(strict_types=1);

namespace KnotholeDisk\WebDav\Handler;

use KnotholeDisk\File\FileNameHelper;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\Http\Response;
use KnotholeDisk\WebDav\WebDavHttp;
use KnotholeDisk\WebDav\WebDavPathResolver;

final class MkcolHandler
{
    public function __construct(
        private WebDavPathResolver $resolver,
        private FolderRepository $folders,
        private FileRepository $files
    ) {
    }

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
