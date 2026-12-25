<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RuntimeException;
use InvalidArgumentException;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class WebDavPageController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireUser('login.php');
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $db = $this->ctx->db;
        $service = $this->ctx->services()->user()->webDavAccounts();
        $session = $this->ctx->session;
        $flash = '';
        $newCredentials = $session->get('webdav_new_credentials');
        $session->remove('webdav_new_credentials');
        if (!is_array($newCredentials)) {
            $newCredentials = null;
        }
        $request = $this->ctx->request;
        if ($request->isPost()) {
            if (!Security::csrfVerify($request->postString('csrf')) || !Http::checkRefererHost()) {
                $flash = '请求验证失败，请刷新后重试。';
            } else {
                $action = $request->postString('action');
                $accountId = $request->postInt('id');
                try {
                    if ($action === 'create') {
                        $credential = $service->createAccount($request->postString('name'), $request->postInt('root_folder_id', -1));
                        $session->set('webdav_new_credentials', ['id' => $credential['id'], 'password' => $credential['password']]);
                        return Response::redirect('webdav.php');
                    }
                    if ($action === 'rotate') {
                        $credential = $service->rotatePassword($accountId);
                        $session->set('webdav_new_credentials', ['id' => $credential['id'], 'password' => $credential['password']]);
                        return Response::redirect('webdav.php');
                    }
                    if ($action === 'toggle') {
                        $service->toggleAccount($accountId);
                        return Response::redirect('webdav.php');
                    }
                    if ($action === 'delete') {
                        $service->deleteAccount($accountId);
                        return Response::redirect('webdav.php');
                    }
                    $flash = '连接不存在或操作无效。';
                } catch (InvalidArgumentException|RuntimeException $e) {
                    $flash = $e->getMessage();
                }
            }
        }
        $accounts = $service->listAccounts();
        $newCredentialEntry = null;
        if ($newCredentials !== null) {
            foreach ($accounts as $entry) {
                if (intval($entry['id']) === intval($newCredentials['id'] ?? 0)) {
                    $newCredentialEntry = $entry;
                    break;
                }
            }
        }
        $flashIsError = $flash !== '' && (
            str_contains($flash, '失败') || str_contains($flash, '无效') || str_contains($flash, '请填写')
            || str_contains($flash, '不存在') || str_contains($flash, '错误')
        );
        $webdavUrl = (Http::isHttps() ? 'https://' : 'http://') . (string) $request->server('HTTP_HOST', '') . '/webdav/';
        return Response::html(View::htmlPage('user/webdav', [
            'title' => 'WebDAV 同步 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => [
                'user-center/dashboard.css',
                'user-center/sections.css',
                'user-center/security.css',
                'webdav.css',
            ],
            'pageJs' => ['webdav.js'],
            'accounts' => $accounts,
            'folderOptions' => $service->folderOptions(),
            'newCredentialEntry' => $newCredentialEntry,
            'newCredentials' => $newCredentials,
            'flash' => $flash,
            'flashIsError' => $flashIsError,
            'csrf' => Security::csrfToken(),
            'webdavUrl' => $webdavUrl,
        ]));
    }
}
