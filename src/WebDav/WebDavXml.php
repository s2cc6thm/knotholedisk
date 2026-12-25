<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FolderRecord;

final class WebDavXml
{
    /**
     * @param list<array{href: string, kind: string, row: FileRecord|FolderRecord}> $items
     */
    public static function document(array $items): string
    {
        $xml = '<?xml version="1.0" encoding="utf-8"?><d:multistatus xmlns:d="DAV:">';
        foreach ($items as $item) {
            $row = $item['row'];
            $xml .= $row instanceof FolderRecord
                ? self::folderResponse($item['href'], $row)
                : self::fileResponse($item['href'], $row);
        }
        return $xml . '</d:multistatus>';
    }

    private static function folderResponse(string $href, FolderRecord $row): string
    {
        $modified = $row->updatedAt ?? $row->createdAt ?? date('Y-m-d H:i:s');
        return '<d:response><d:href>' . htmlspecialchars($href, ENT_XML1, 'UTF-8') . '</d:href><d:propstat><d:prop>'
            . '<d:resourcetype><d:collection/></d:resourcetype>'
            . '<d:getlastmodified>' . gmdate('D, d M Y H:i:s', (int) strtotime($modified)) . ' GMT</d:getlastmodified>'
            . '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
    }

    private static function fileResponse(string $href, FileRecord $row): string
    {
        $modified = $row->lasttime ?: $row->addtime;
        $mtime = strtotime((string) $modified);
        $etag = htmlspecialchars('"' . $row->hash . '"', ENT_XML1, 'UTF-8');
        $length = '<d:getcontentlength>' . $row->size . '</d:getcontentlength>';
        $type = '<d:getcontenttype>' . htmlspecialchars(FileFormatter::minetype($row->type), ENT_XML1, 'UTF-8') . '</d:getcontenttype>';
        return '<d:response><d:href>' . htmlspecialchars($href, ENT_XML1, 'UTF-8') . '</d:href><d:propstat><d:prop>'
            . '<d:resourcetype/>' . $length . $type
            . '<d:getlastmodified>' . gmdate('D, d M Y H:i:s', (int) $mtime) . ' GMT</d:getlastmodified>'
            . '<d:getetag>' . $etag . '</d:getetag>'
            . '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
    }
}
