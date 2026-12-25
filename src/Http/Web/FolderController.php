<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Security\HtmlSanitizer;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

final class FolderController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $shareKey = $request->queryString('key');
        $inputPwd = $request->hasQuery('pwd') ? $request->queryString('pwd') : null;
        if ($shareKey === '') {
            return StatusPage::response([
                'code' => 400,
                'badge' => '400',
                'tone' => 'warning',
                'icon' => 'fa-folder-open-o',
                'title' => '分享链接无效',
                'message' => '缺少文件夹分享标识，请检查链接是否完整。',
            ]);
        }

        $folders = $this->ctx->services()->file()->folders();
        $folderRow = $folders->findSharedByKey($shareKey);
        if ($folderRow === null) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-folder-open-o',
                'title' => '文件夹分享不存在或已失效',
                'message' => '该文件夹分享可能已被取消或目录已被移除。',
            ]);
        }

        $isOwner = $isLoggedIn && $uid === intval($folderRow->uid);
        $needPwd = $folderRow->shareNeedPwd === 1 && !$isOwner;
        $pageCss = ['folder.css'];
        if ($needPwd) {
            $storedPwd = $folderRow->sharePwd;
            $pwdValid = $inputPwd !== null && $storedPwd !== '' && FilePasswordService::verify($inputPwd, $storedPwd);
            if (!$pwdValid) {
                return Response::html(View::htmlPage('pages/folder', [
                    'title' => '请输入访问密码 - ' . (string) ($conf['title'] ?? ''),
                    'pageCss' => $pageCss,
                    'pageJs' => ['password-gate.js'],
                    'locked' => true,
                    'shareKey' => $shareKey,
                    'pwdError' => $inputPwd !== null,
                ]));
            }
        }

        $ownerUid = intval($folderRow->uid);
        $folderId = intval($folderRow->folderId);
        $shareService = $this->ctx->services()->file()->fileShare();
        $folderItems = [];
        foreach ($folders->listByParent($ownerUid, $folderId) as $child) {
            $child = $shareService->ensureFolderShareKey($child);
            $folderItems[] = [
                'name' => $child->name,
                'url' => './folder.php?key=' . rawurlencode((string) ($child->shareKey ?? '')),
                'updated_at' => (string) ($child->updatedAt ?? ''),
            ];
        }
        $fileItems = [];
        $fileRows = ($this->ctx->services()->file()->files())->listActiveInFolder($ownerUid, $folderId);
        foreach ($fileRows as $file) {
            $name = $file->name;
            $type = strtolower($file->type);
            if ($type === '') {
                $type = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            }
            $meta = FileFormatter::fileTypeMeta($type);
            $fileItems[] = [
                'name' => $name,
                'href' => './file.php?hash=' . rawurlencode($file->hash),
                'size_text' => FileFormatter::sizeFormat($file->size),
                'addtime' => (string) ($file->addtime ?? ''),
                'tone' => (string) ($meta['tone'] ?? 'file'),
                'icon' => (string) ($meta['icon'] ?? 'fa-file-o'),
            ];
        }
        $notice = $folderRow->shareNotice;
        $noticeHtml = $notice !== '' ? HtmlSanitizer::sanitize($notice) : '';

        return Response::html(View::htmlPage('pages/folder', [
            'title' => $folderRow->name !== '' ? $folderRow->name : '文件夹分享' . ' - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => $pageCss,
            'locked' => false,
            'shareKey' => $shareKey,
            'folder' => [
                'name' => $folderRow->name,
                'updated_at' => (string) ($folderRow->updatedAt ?? ''),
            ],
            'noticeHtml' => $noticeHtml,
            'folders' => $folderItems,
            'files' => $fileItems,
            'totalFolders' => count($folderItems),
            'totalFiles' => count($fileItems),
        ]));
    }
}
