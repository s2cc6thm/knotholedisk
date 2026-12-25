<?php

declare(strict_types=1);

use RainbowDrive\Admin\AnnouncementAdminService;
use RainbowDrive\Admin\SettingsAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';
$db = App::db();
$conf = App::conf();
Auth::requireAdmin('login.php');
$csrf = Security::csrfToken();
$settings = new SettingsAdminService($db);
$announcements = new AnnouncementAdminService($db);
$mod = $settings->normalizeMod(Request::str($_GET, 'mod', 'site'));
if ($mod === 'account' && Request::isPost() && Request::str($_POST, 'do') === 'submit') {
    if (!Http::checkRefererHost() || !Security::csrfVerify()) {
        Http::showmsg('请求验证失败，请刷新页面后重试！', 3);
    }
    $result = $settings->saveAccount($_POST, $conf);
    Http::showmsg((string) $result['msg'], !empty($result['ok']) ? 1 : 3);
}
$extra = [];
if ($mod === 'announcement') {
    if (Request::isPost() && isset($_POST['do'])) {
        if (!Http::checkRefererHost()) {
            exit;
        }
        $do = (string) $_POST['do'];
        if ($do === 'add' || $do === 'edit') {
            $result = $announcements->save($do, $_POST);
            Http::showmsg((string) $result['msg'], !empty($result['ok']) ? 1 : 3);
        } elseif ($do === 'delete') {
            $ok = $announcements->delete(Request::int($_POST, 'id'));
            JsonResponse::send($ok ? ['code' => 0, 'msg' => '删除成功'] : ['code' => -1, 'msg' => '删除失败']);
        } elseif ($do === 'toggle') {
            $ok = $announcements->toggle(Request::int($_POST, 'id'), Request::int($_POST, 'status'));
            JsonResponse::send($ok ? ['code' => 0, 'msg' => '操作成功'] : ['code' => -1, 'msg' => '操作失败']);
        }
    }
    $action = Request::str($_GET, 'action', 'list');
    $editItem = null;
    if ($action === 'edit' && isset($_GET['id'])) {
        $editItem = $announcements->find(Request::int($_GET, 'id'));
    }
    $extra = [
        'action' => $action,
        'announcements' => $announcements->list(),
        'editItem' => $editItem,
    ];
}
$pageJs = ['admin-set.js'];
if ($mod === 'announcement') {
    array_unshift($pageJs, 'admin-set-announcement.js');
}
if ($mod === 'iptype') {
    array_unshift($pageJs, 'admin-set-ip.js');
}
$data = array_merge([
    'title' => '系统设置',
    'pageCss' => ['admin-set.css', 'admin-pages/common.css'],
    'pageJs' => $pageJs,
    'csrf' => $csrf,
    'mod' => $mod,
    'currentTitle' => $settings->titleFor($mod),
], $settings->pageData($mod, $conf), $extra);
View::admin('admin/pages/set', $data);
