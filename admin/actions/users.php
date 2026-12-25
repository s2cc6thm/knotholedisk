<?php

declare(strict_types=1);

use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\User\QuotaService;

if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($act) {
    case 'userList':
        $where = ' 1=1';
        $params = [];
        $dstatus = Request::int($_POST, 'dstatus', -1);
        if ($dstatus > -1) {
            $where .= ' AND `enable`=:enable';
            $params[':enable'] = $dstatus;
        }
        $kw = Request::str($_POST, 'kw');
        if ($kw !== '') {
            $type = Request::int($_POST, 'type');
            if ($type === 1) {
                $where .= ' AND `uid`=:kw_uid';
                $params[':kw_uid'] = $kw;
            } elseif ($type === 2) {
                $where .= ' AND (`qq_openid`=:kw_openid OR `wx_openid`=:kw_openid)';
                $params[':kw_openid'] = $kw;
            } elseif ($type === 3) {
                $where .= ' AND `nickname` LIKE :kw_like';
                $params[':kw_like'] = '%' . $kw . '%';
            } elseif ($type === 4) {
                $where .= ' AND `regip`=:kw_regip';
                $params[':kw_regip'] = $kw;
            } elseif ($type === 5) {
                $where .= ' AND `username`=:kw_username';
                $params[':kw_username'] = $kw;
            }
        }
        $offset = max(0, Request::int($_POST, 'offset'));
        $limit = max(1, min(500, Request::int($_POST, 'limit', 20)));
        $total = $DB->getColumn("SELECT count(*) from pre_user WHERE{$where}", $params);
        $list = $DB->getAll("SELECT * FROM pre_user WHERE{$where} order by uid desc limit {$offset},{$limit}", $params);
        foreach ($list as &$u) {
            unset($u['password']);
            $u['storage_total'] = QuotaService::getUserStorageLimitBytes($u, $conf);
            $trafficInfo = QuotaService::getTrafficQuota($u['uid'], null, $DB, $conf);
            $u['traffic_total'] = isset($trafficInfo['quota_limit']) ? intval($trafficInfo['quota_limit']) : 0;
        }
        unset($u);
        JsonResponse::send(['total' => $total, 'rows' => $list]);
        break;

    case 'setUserEnable':
        $targetUid = Request::int($_POST, 'uid');
        $enable = Request::int($_POST, 'enable');
        $sql = $enable === 1
            ? "UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid"
            : "UPDATE pre_user SET enable=:enable WHERE uid=:uid";
        $params = $enable === 1 ? [':uid' => $targetUid] : [':enable' => $enable, ':uid' => $targetUid];
        if ($DB->exec($sql, $params) !== false) {
            JsonResponse::success([], '修改用户成功！');
        }
        JsonResponse::error('修改用户失败，请稍后重试');
        break;

    case 'saveUserInfo':
        $targetUid = Request::int($_POST, 'uid');
        $level = Request::int($_POST, 'level');
        if ($DB->exec("UPDATE pre_user SET level=:level WHERE uid=:uid", [':level' => $level, ':uid' => $targetUid]) !== false) {
            JsonResponse::success([], '修改用户成功！');
        }
        JsonResponse::error('修改用户失败，请稍后重试');
        break;

    case 'saveUserQuota':
        $targetUid = Request::int($_POST, 'uid');
        $storageQuotaMb = floatval(Request::post('storage_quota_mb', 0));
        $trafficQuotaMb = floatval(Request::post('traffic_quota_mb', 0));
        $storageBytes = $storageQuotaMb > 0 ? intval($storageQuotaMb * 1048576) : 0;
        $trafficBytes = $trafficQuotaMb > 0 ? intval($trafficQuotaMb * 1048576) : 0;
        if ($DB->exec("UPDATE pre_user SET u_storage_quota=:s, u_traffic_quota=:t WHERE uid=:uid", [':s' => $storageBytes, ':t' => $trafficBytes, ':uid' => $targetUid]) !== false) {
            JsonResponse::success([], '用户配额已更新');
        }
        JsonResponse::error('更新失败，请稍后重试');
        break;

    case 'delUser':
        $targetUid = Request::int($_POST, 'uid');
        $row = $DB->getRow("select * from pre_user where uid=:uid limit 1", [':uid' => $targetUid]);
        if (!$row) {
            JsonResponse::error('当前用户不存在！');
        }
        if ($DB->exec("DELETE FROM pre_user WHERE uid=:uid", [':uid' => $targetUid])) {
            JsonResponse::success([], '删除用户成功！');
        }
        JsonResponse::error('删除用户失败，请稍后重试');
        break;
}
