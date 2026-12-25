<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\File\FileFormatter;

final class WebDavXml
{
    public static function document(array $items): string
    {
        $xml = '<?xml version="1.0" encoding="utf-8"?><d:multistatus xmlns:d="DAV:">';
        foreach ($items as $item) {
            $xml .= self::propResponse((string) $item['href'], (string) $item['kind'], (array) $item['row']);
        }
        return $xml . '</d:multistatus>';
    }

    private static function propResponse(string $href, string $kind, array $row): string
    {
        $modified = $kind === 'folder'
            ? (string) ($row['updated_at'] ?? $row['created_at'] ?? date('Y-m-d H:i:s'))
            : (string) ($row['lasttime'] ?: $row['addtime']);
        $etag = $kind === 'file' ? htmlspecialchars('"' . $row['hash'] . '"', ENT_XML1, 'UTF-8') : '';
        $length = $kind === 'file' ? '<d:getcontentlength>' . (int) $row['size'] . '</d:getcontentlength>' : '';
        $type = $kind === 'file' ? '<d:getcontenttype>' . htmlspecialchars(FileFormatter::minetype((string) $row['type']), ENT_XML1, 'UTF-8') . '</d:getcontenttype>' : '';
        $resourceType = $kind === 'folder' ? '<d:resourcetype><d:collection/></d:resourcetype>' : '<d:resourcetype/>';
        return '<d:response><d:href>' . htmlspecialchars($href, ENT_XML1, 'UTF-8') . '</d:href><d:propstat><d:prop>'
            . $resourceType . $length . $type
            . '<d:getlastmodified>' . gmdate('D, d M Y H:i:s', (int) strtotime($modified)) . ' GMT</d:getlastmodified>'
            . ($etag !== '' ? '<d:getetag>' . $etag . '</d:getetag>' : '')
            . '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
    }
}
