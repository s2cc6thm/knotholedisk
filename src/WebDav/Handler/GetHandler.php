<?php

declare(strict_types=1);

/* WebDAV GET/HEAD 处理器：返回目录占位响应、文件元数据头或文件内容流。 */

namespace RainbowDrive\WebDav\Handler;

use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRecord;
use RainbowDrive\Http\Response;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\WebDav\WebDavHttp;

final class GetHandler
{
    public function __construct(
        private FileWriteRepository $writes,
        private StorageInterface $stor
    ) {
    }

    /**
     * @param array{kind: string, row: FileRecord|FolderRecord}|false $target
     */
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
