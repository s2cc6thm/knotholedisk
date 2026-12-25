<?php

declare(strict_types=1);

/* WebDAV 路径解析结果类型解包工具，统一处理文件夹/文件目标的行对象。 */

namespace RainbowDrive\WebDav\Handler;

use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FolderRecord;
use RainbowDrive\WebDav\WebDavHttp;

final class WebDavTargetRow
{
    /**
     * @param array{kind: string, row: FileRecord|FolderRecord} $target
     */
    public static function folder(array $target): FolderRecord
    {
        $row = $target['row'];
        if (!$row instanceof FolderRecord) {
            WebDavHttp::fail(404);
        }
        return $row;
    }

    /**
     * @param array{kind: string, row: FileRecord|FolderRecord} $target
     */
    public static function file(array $target): FileRecord
    {
        $row = $target['row'];
        if (!$row instanceof FileRecord) {
            WebDavHttp::fail(404);
        }
        return $row;
    }
}
