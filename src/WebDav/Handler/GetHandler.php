<?php

declare(strict_types=1);

namespace KnotholeDisk\WebDav\Handler;

use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\FolderRecord;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\WebDav\WebDavHttp;

final class GetHandler
{
    public function __construct(
        private FileWriteRepository $writes,
        private StorageInterface $stor
    ) {
    }

    public function handle(string $method, array|false $target): Response
    {
        if ($target === false) {
            WebDavHttp::fail(404);
        }
        if ($target['kind'] === 'folder') {
            return Response::empty(200, ['Content-Type' => 'httpd/unix-directory']);
        }
        $row = WebDavTargetRow::file($target);
        $headers = [
            'Content-Type' => FileFormatter::minetype($row->type),
            'Content-Length' => (string) $row->size,
            'ETag' => '"' . $row->hash . '"',
        ];
        if ($method === 'HEAD') {
            return Response::empty(200, $headers);
        }
        $this->writes->incrementDownload($row->id);
        $stor = $this->stor;
        $hash = $row->hash;
        return Response::stream(static function () use ($stor, $hash): void {
            $stor->downfile($hash);
        }, 200, $headers);
    }
}
