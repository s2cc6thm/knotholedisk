<?php

declare(strict_types=1);

namespace KnotholeDisk\WebDav\Handler;

use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FolderRecord;
use KnotholeDisk\WebDav\WebDavHttp;

final class WebDavTargetRow
{

    public static function folder(array $target): FolderRecord
    {
        $row = $target['row'];
        if (!$row instanceof FolderRecord) {
            WebDavHttp::fail(404);
        }
        return $row;
    }

    public static function file(array $target): FileRecord
    {
        $row = $target['row'];
        if (!$row instanceof FileRecord) {
            WebDavHttp::fail(404);
        }
        return $row;
    }
}
