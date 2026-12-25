<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileLifecycleService;

if (!defined('IN_CRONLITE') || !defined('AJAX_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($act) {
    case 'toggle_hide':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        $id = Request::int($_POST, 'id');
        $row = $DB->getRow("SELECT * FROM pre_file WHERE id=:id", [':id' => $id]);
        if (!$row) {
            JsonResponse::error('文件不存在');
        }
        if (!FileAccessPolicy::owns($row, Auth::isUser(), Auth::id())) {
            JsonResponse::error('无权限');
        }
        if (file_payment_is_required($row)) {
            JsonResponse::error('付费文件默认为隐藏状态，取消付费后才能显示');
        }
        $newHide = intval($row['hide']) === 1 ? 0 : 1;
        $DB->exec("UPDATE pre_file SET hide=:hide WHERE id=:id", [':hide' => $newHide, ':id' => $id]);
        JsonResponse::success(['hide' => $newHide], '操作成功');
        break;

    case 'sync_guest_ids':
        $ids = Request::post('ids', []);
        if (!is_array($ids)) {
            JsonResponse::error('Invalid data');
        }
        if (!isset($_SESSION['fileids'])) {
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
        if (count($newIds) > 0) {
            add_guest_file_id($newIds);
        }
        JsonResponse::success(['count' => count($newIds)], '同步成功');
        break;

    case 'setFilePrice':
        if (!Auth::isUser()) {
            JsonResponse::error('请先登录');
        }
        if (!csrf_verify()) {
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
        $file = $DB->getRow("SELECT id FROM pre_file WHERE hash=:hash AND uid=:uid LIMIT 1", [':hash' => $hash, ':uid' => Auth::id()]);
        if (!$file) {
            JsonResponse::error('文件不存在或无权限');
        }
        $enabled = $price > 0 ? 1 : 0;
        if ($DB->exec("UPDATE pre_file SET pay_enabled=:enabled,pay_price=:price,hide=:hide WHERE id=:id", [':enabled' => $enabled, ':price' => $price, ':hide' => $enabled, ':id' => $file['id']]) === false) {
            JsonResponse::error('保存失败');
        }
        $msg = $enabled ? '已设置付费查看 ¥' . number_format($price, 2) . '，文件已自动隐藏' : '已取消付费查看，文件已恢复显示';
        JsonResponse::success(['hide' => $enabled], $msg);
        break;

    case 'deleteFile':
        $hash = Request::str($_POST, 'hash');
        if ($hash === '') {
            JsonResponse::error('no hash');
        }
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        if (!preg_match('/^[0-9a-z]{32}$/i', $hash)) {
            JsonResponse::error('hash error');
        }
        $row = $DB->getRow("SELECT * FROM `pre_file` WHERE `hash`=:hash", [':hash' => $hash]);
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
        $lifecycle = new FileLifecycleService($DB);
        $deleted = (Auth::isUser() && intval($row['uid']) > 0)
            ? $lifecycle->softDelete($row, Auth::id(), 'user')
            : $lifecycle->hardDelete($row, Auth::isUser() ? 'user' : 'guest', Auth::isUser() ? Auth::id() : 0);
        if ($deleted) {
            JsonResponse::success([], '删除文件成功！');
        }
        JsonResponse::error('删除文件失败，请稍后重试');
        break;
}
