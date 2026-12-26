<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\File\FileAccessPolicy;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FilePasswordService;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\File\FolderRecord;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Security\HtmlSanitizer;
use KnotholeDisk\Security\LoginRateLimiter;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;

final class FolderController extends Controller
{
    private const PASSWORD_RATE_LIMIT = 10;
    private const PASSWORD_RATE_WINDOW = 300;

    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $shareKey = $request->queryString('key');
        if ($shareKey === '') {
            $shareKey = $request->postString('key');
        }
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
            $gate = $this->handlePasswordGate($folderRow, $shareKey, $pageCss);
            if ($gate instanceof Response) {
                return $gate;
            }
        }

        $ownerUid = intval($folderRow->uid);
        $folderId = intval($folderRow->folderId);
        $folderItems = [];
        foreach ($folders->listByParent($ownerUid, $folderId) as $child) {
            $childKey = $child->shareKey;
            if ($childKey === null && !$isOwner) {
                continue;
            }
            $folderItems[] = [
                'name' => $child->name,
                'url' => $childKey !== null ? './folder.php?key=' . rawurlencode($childKey) : '',
                'updated_at' => (string) ($child->updatedAt ?? ''),
            ];
        }
        $fileItems = [];
        $fileRows = ($this->ctx->services()->file()->files())->listActiveInFolder($ownerUid, $folderId);
        foreach ($fileRows as $file) {
            if (!$isOwner) {
                if ($file->hide === 1 || FilePaymentPolicy::isRequired($file) || $file->isBlocked() || !FileSharePolicy::isDirectEnabled($file)) {
                    continue;
                }
            }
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

        return Response::html(View::htmlPageForContext($this->ctx, 'pages/folder', [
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

    private function handlePasswordGate(FolderRecord $folderRow, string $shareKey, array $pageCss): ?Response
    {
        $session = $this->ctx->session;
        $storedPwd = $folderRow->sharePwd;
        if ($storedPwd !== '' && FileAccessPolicy::isFolderPasswordUnlocked($folderRow->folderId, $storedPwd, $session)) {
            return null;
        }
        $request = $this->ctx->request;
        $isPost = $request->isPost() && $request->hasPost('pwd');
        $input = '';
        if ($isPost) {
            $input = $request->postString('pwd');
        } elseif ($request->hasQuery('pwd')) {
            $input = $request->queryString('pwd');
        }
        if ($input === '') {
            return $this->gateResponse($shareKey, $pageCss);
        }
        if ($isPost && !$this->ctx->csrf()->verifyRequest()) {
            return $this->gateResponse($shareKey, $pageCss, true);
        }
        $scope = 'folder_pwd:' . $folderRow->folderId;
        $ip = $this->ctx->clientIp();
        if (!LoginRateLimiter::isAllowed($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW)) {
            return $this->gateResponse($shareKey, $pageCss, false, true);
        }
        if ($storedPwd === '' || !FilePasswordService::verify($input, $storedPwd)) {
            LoginRateLimiter::recordFailure($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW);
            return $this->gateResponse($shareKey, $pageCss, true);
        }
        LoginRateLimiter::reset($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW);
        FileAccessPolicy::grantFolderPasswordUnlock($folderRow->folderId, $storedPwd, $session);
        return Response::redirect('folder.php?key=' . rawurlencode($shareKey));
    }

    private function gateResponse(string $shareKey, array $pageCss, bool $pwdError = false, bool $pwdLocked = false): Response
    {
        return Response::html(View::htmlPageForContext($this->ctx, 'pages/folder', [
            'title' => '请输入访问密码 - ' . (string) ($this->ctx->conf['title'] ?? ''),
            'pageCss' => $pageCss,
            'pageJs' => ['password-gate.js'],
            'locked' => true,
            'shareKey' => $shareKey,
            'pwdError' => $pwdError,
            'pwdLocked' => $pwdLocked,
            'csrfToken' => $this->ctx->csrf()->token(),
        ]));
    }
}
