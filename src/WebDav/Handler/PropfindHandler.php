<?php

declare(strict_types=1);

namespace KnotholeDisk\WebDav\Handler;

use KnotholeDisk\Http\Response;
use KnotholeDisk\WebDav\WebDavHttp;
use KnotholeDisk\WebDav\WebDavPathResolver;
use KnotholeDisk\WebDav\WebDavXml;

final class PropfindHandler
{
    public function __construct(private WebDavPathResolver $resolver)
    {
    }

    public function handle(array $server, array $account, array $parts, array|false $target): Response
    {
        if ($target === false) {
            WebDavHttp::fail(404);
        }
        $items = [[
            'href' => WebDavHttp::buildHref($server, $parts, $target['kind'] === 'folder'),
            'kind' => $target['kind'],
            'row' => $target['row'],
        ]];
        $depth = strtolower((string) ($server['HTTP_DEPTH'] ?? '1'));
        if ($target['kind'] === 'folder' && $depth !== '0') {
            $children = $this->resolver->children(intval($account['uid']), WebDavTargetRow::folder($target)->folderId);
            foreach ($children['folders'] as $folder) {
                $items[] = [
                    'href' => WebDavHttp::buildHref($server, array_merge($parts, [(string) $folder->name]), true),
                    'kind' => 'folder',
                    'row' => $folder,
                ];
            }
            foreach ($children['files'] as $file) {
                $items[] = [
                    'href' => WebDavHttp::buildHref($server, array_merge($parts, [(string) $file->name]), false),
                    'kind' => 'file',
                    'row' => $file,
                ];
            }
        }
        return Response::text(WebDavXml::document($items), 207)
            ->withHeader('Content-Type', 'application/xml; charset=utf-8');
    }
}
