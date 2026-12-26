<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminFileQuery
{
    use RequestValues;

    public function __construct(
        public readonly string $kw,
        public readonly int $block,
        public readonly int $uid,
        public readonly int $folderId,
        public readonly int $page
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $blockRaw = $request->query('block');
        $uidRaw = $request->query('uid');
        $folderRaw = $request->query('folder_id');
        $pageRaw = $request->query('page');
        return new self(
            kw: self::queryStringValue($request, 'kw'),
            block: is_scalar($blockRaw) ? (int) $blockRaw : -1,
            uid: is_scalar($uidRaw) ? (int) $uidRaw : 0,
            folderId: is_scalar($folderRaw) ? max(0, (int) $folderRaw) : 0,
            page: is_scalar($pageRaw) ? max(1, (int) $pageRaw) : 1
        );
    }
}
