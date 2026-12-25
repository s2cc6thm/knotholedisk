<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\WebDav\WebDavAccountRepository;
use RainbowDrive\WebDav\WebDavAccountService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

Auth::requireUser('login.php');
$db = App::db();
$conf = App::conf();
$uid = Auth::id();
$service = new WebDavAccountService(new WebDavAccountRepository($db), new FolderRepository($db), $uid);
$flash = '';
$newCredentials = $_SESSION['webdav_new_credentials'] ?? null;
unset($_SESSION['webdav_new_credentials']);
if (!is_array($newCredentials)) {
    $newCredentials = null;
}
if (Request::isPost()) {
    if (!Security::csrfVerify(Request::str($_POST, 'csrf')) || !Http::checkRefererHost()) {
        $flash = '请求验证失败，请刷新后重试。';
    } else {
        $action = Request::str($_POST, 'action');
        $accountId = Request::int($_POST, 'id');
        try {
            if ($action === 'create') {
                $credential = $service->createAccount(Request::str($_POST, 'name'), Request::int($_POST, 'root_folder_id', -1));
                $_SESSION['webdav_new_credentials'] = ['id' => $credential['id'], 'password' => $credential['password']];
                header('Location: webdav.php');
                exit;
            }
            if ($action === 'rotate') {
                $credential = $service->rotatePassword($accountId);
                $_SESSION['webdav_new_credentials'] = ['id' => $credential['id'], 'password' => $credential['password']];
                header('Location: webdav.php');
                exit;
            }
            if ($action === 'toggle') {
                $service->toggleAccount($accountId);
                header('Location: webdav.php');
                exit;
            }
            if ($action === 'delete') {
                $service->deleteAccount($accountId);
                header('Location: webdav.php');
                exit;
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
$webdavUrl = (Http::isHttps() ? 'https://' : 'http://') . (string) ($_SERVER['HTTP_HOST'] ?? '') . '/webdav/';
View::page('user/webdav', [
    'title' => 'WebDAV 同步 - ' . (string) ($conf['title'] ?? ''),
    'pageCss' => ['user_center.css', 'webdav.css'],
    'pageJs' => ['user/webdav.js'],
    'accounts' => $accounts,
    'folderOptions' => $service->folderOptions(),
    'newCredentialEntry' => $newCredentialEntry,
    'newCredentials' => $newCredentials,
    'flash' => $flash,
    'flashIsError' => $flashIsError,
    'csrf' => Security::csrfToken(),
    'webdavUrl' => $webdavUrl,
]);
