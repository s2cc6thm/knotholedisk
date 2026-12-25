<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\Upload\UploadRequestInput;

final class UploadController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $act = $request->queryString('act');
        $method = $request->method;

        if ($act === '' && $method !== 'POST') {
            $conf = $this->ctx->conf;
            if (intval($conf['forcelogin'] ?? 0) === 1 && !$this->ctx->isLoggedIn()) {
                return Response::redirect('./user/login.php');
            }
            $db = $this->ctx->db;
            $selectedFolderId = $this->ctx->isLoggedIn() ? max(0, $request->queryInt('folder_id')) : 0;
            if ($selectedFolderId > 0) {
                $folderRow = $db->getRow(
                    'SELECT folder_id FROM pre_folder WHERE folder_id=:fid AND uid=:uid LIMIT 1',
                    [':fid' => $selectedFolderId, ':uid' => $this->ctx->uid()]
                );
                if (!is_array($folderRow)) {
                    $selectedFolderId = 0;
                }
            }
            $folderOptions = [['id' => 0, 'name' => '根目录', 'depth' => 0]];
            if ($this->ctx->isLoggedIn()) {
                $folders = $this->ctx->services()->file()->folders()->listAllForLabel($this->ctx->uid());
                $children = [];
                foreach ($folders as $folder) {
                    $children[intval($folder->parentId)][] = $folder;
                }
                $appendChildren = static function (int $parentId, int $depth) use (&$appendChildren, &$folderOptions, $children): void {
                    foreach ($children[$parentId] ?? [] as $folder) {
                        $folderId = intval($folder->folderId);
                        $folderOptions[] = [
                            'id' => $folderId,
                            'name' => str_repeat('　', $depth) . (string) $folder->name,
                            'depth' => $depth,
                        ];
                        $appendChildren($folderId, $depth + 1);
                    }
                };
                $appendChildren(0, 1);
            }
            return Response::html(View::htmlPage('pages/upload', [
                'title' => '上传文件 - ' . (string) ($conf['title'] ?? ''),
                'pageCss' => ['upload.css'],
                'pageJs' => ['spark-md5.min.js', 'batch_upload.js', 'upload/config.js', 'upload/queue.js', 'upload/drag-drop.js', 'upload/page.js'],
                'cdnJs' => ['layer_js'],
                'bodyClassExtra' => 'page-upload',
                'csrfToken' => Security::csrfToken(),
                'selectedFolderId' => $selectedFolderId,
                'folderOptions' => $folderOptions,
                'uploadRedirect' => $this->ctx->isLoggedIn() ? 'user/disk.php' : 'tour/index.php',
            ]));
        }

        if ($method !== 'POST' && !Http::checkRefererHost()) {
            return Response::jsonError('非法请求', 403, 403);
        }

        $service = $this->ctx->services()->file()->upload();
        return Response::json($service->handleRequest(UploadRequestInput::fromRequest($request, $act)));
    }
}
