<?php

declare(strict_types=1);

use RainbowDrive\Billing\FilePaymentService;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\GuestSession;
use RainbowDrive\Support\Security;
use RainbowDrive\User\FileActionService;

if (!defined('APP_BOOTED')) {
    http_response_code(404);
    exit;
}

$db = App::db();
$conf = App::conf();
$files = new FileActionService($db);
$action = Request::str($_GET, 'act');

switch ($action) {
    case 'toggle_hide':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        $id = Request::int($_POST, 'id');
        $row = $files->findById($id);
        if (!$row) {
            JsonResponse::error('文件不存在');
        }
        if (!FileAccessPolicy::owns($row, Auth::isUser(), Auth::id())) {
            JsonResponse::error('无权限');
        }
        if (FilePaymentPolicy::isRequired($row)) {
            JsonResponse::error('付费文件默认为隐藏状态，取消付费后才能显示');
        }
        $newHide = $files->toggleHide($row);
        JsonResponse::success(['hide' => $newHide], '操作成功');
        break;

    case 'sync_guest_ids':
        $ids = Request::post('ids', []);
        if (!is_array($ids)) {
            JsonResponse::error('Invalid data');
        }
        if (!isset($_SESSION['fileids']) || !is_array($_SESSION['fileids'])) {
            $_SESSION['fileids'] = [];
        }
        $newIds = [];
        foreach ($ids as $id) {
            $id = intval($id);
            if ($id > 0) {
                if (!in_array($id, $_SESSION['fileids'], true)) {
                    $_SESSION['fileids'][] = $id;
                }
                $newIds[] = $id;
            }
        }
        if ($newIds !== []) {
            GuestSession::addGuestFileId($newIds);
        }
        JsonResponse::success(['count' => count($newIds)], '同步成功');
        break;

    case 'setFilePrice':
        if (!Auth::isUser()) {
            JsonResponse::error('请先登录');
        }
        if (!Security::csrfVerify()) {
            JsonResponse::error('请求已过期');
        }
        $hash = Request::str($_POST, 'hash');
        $price = round(floatval(Request::post('price', 0)), 2);
        if (!preg_match('/^[0-9a-z]{32}$/i', $hash)) {
            JsonResponse::error('文件参数错误');
        }
        if ($price < 0 || $price > 999999.99) {
            JsonResponse::error('金额范围不合法');
        }
        $file = $files->findOwnedByHash($hash, Auth::id());
        if (!$file) {
            JsonResponse::error('文件不存在或无权限');
        }
        if (!$files->setPrice(intval($file['id']), $price)) {
            JsonResponse::error('保存失败');
        }
        $enabled = $price > 0 ? 1 : 0;
        $msg = $enabled
            ? '已设置付费查看 ¥' . number_format($price, 2) . '，文件已自动隐藏'
            : '已取消付费查看，文件已恢复显示';
        JsonResponse::success(['hide' => $enabled], $msg);
        break;

    case 'deleteFile':
        $hash = Request::str($_POST, 'hash');
        if ($hash === '') {
            JsonResponse::error('no hash');
        }
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!preg_match('/^[0-9a-z]{32}$/i', $hash)) {
            JsonResponse::error('hash error');
        }
        $row = $files->findByHash($hash);
        if (!$row) {
            JsonResponse::error('文件不存在');
        }
        if (!FileAccessPolicy::owns($row, Auth::isUser(), Auth::id())) {
            JsonResponse::error('无权限');
        }
        if (intval($row['block']) === 1) {
            JsonResponse::error('文件已被冻结，无法删除');
        }
        if (!Auth::isUser() && !FileAccessPolicy::guestOwnsRecent($row)) {
            JsonResponse::error('无法删除7天前的文件');
        }
        $lifecycle = new FileLifecycleService($db, App::stor(), $conf, App::clientIp());
        $deleted = (Auth::isUser() && intval($row['uid'] ?? 0) > 0)
            ? $lifecycle->softDelete($row, Auth::id(), 'user')
            : $lifecycle->hardDelete($row, Auth::isUser() ? 'user' : 'guest', Auth::isUser() ? Auth::id() : 0);
        if ($deleted) {
            JsonResponse::success([], '删除文件成功！');
        }
        JsonResponse::error('删除文件失败，请稍后重试');
        break;
}
