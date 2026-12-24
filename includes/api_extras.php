<?php
if (!defined('IN_CRONLITE')) exit();

class CloudApiQuota
{
    private $db;
    private $uid;
    private $conf;

    public function __construct($db, int $uid, array $conf)
    {
        $this->db = $db;
        $this->uid = $uid;
        $this->conf = $conf;
    }

    public function info(): array
    {
        $res = get_user_resource_info($this->uid);
        if (!is_array($res)) cloud_api_fail('用户不存在', -6);
        return [
            'storage_used' => intval($res['storage_used']),
            'storage_used_formatted' => size_format(intval($res['storage_used'])),
            'storage_total' => intval($res['storage_total']),
            'storage_total_formatted' => size_format(intval($res['storage_total'])),
            'storage_remaining' => intval($res['storage_remaining']),
            'storage_remaining_formatted' => size_format(intval($res['storage_remaining'])),
            'storage_percentage' => round((float)$res['storage_percentage'], 2),
            'traffic_used' => intval($res['traffic_used']),
            'traffic_used_formatted' => size_format(intval($res['traffic_used'])),
            'traffic_total' => intval($res['traffic_total']),
            'traffic_total_formatted' => size_format(intval($res['traffic_total'])),
            'traffic_remaining' => intval($res['traffic_remaining']),
            'traffic_remaining_formatted' => size_format(intval($res['traffic_remaining'])),
            'traffic_percentage' => round((float)$res['traffic_percentage'], 2),
            'storage_extra' => intval($res['storage_extra']),
            'traffic_extra' => intval($res['traffic_extra']),
            'storage_expire' => $res['storage_expire'],
            'traffic_expire' => $res['traffic_expire'],
            'is_storage_unlimited' => intval($res['storage_total']) <= 0,
            'is_traffic_unlimited' => intval($res['traffic_total']) <= 0,
        ];
    }

    public function statsSummary(): array
    {
        $resource = $this->info();
        $fileCount = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND lifecycle_status='active'", [':uid' => $this->uid]));
        $todayUploads = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND lifecycle_status='active' AND addtime>=:today", [':uid' => $this->uid, ':today' => date('Y-m-d 00:00:00')]));
        $totalDownloads = intval($this->db->getColumn("SELECT COALESCE(SUM(count),0) FROM pre_file WHERE uid=:uid AND lifecycle_status='active'", [':uid' => $this->uid]));
        $folderCount = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_folder WHERE uid=:uid", [':uid' => $this->uid]));
        return [
            'resource' => $resource,
            'files' => [
                'total_count' => $fileCount,
                'today_uploads' => $todayUploads,
                'total_downloads' => $totalDownloads,
            ],
            'folders' => [
                'total_count' => $folderCount,
            ],
        ];
    }

    public function diskUsage(): array
    {
        $resource = $this->info();
        $rows = $this->db->getAll("SELECT type, COUNT(*) AS cnt, COALESCE(SUM(size),0) AS total_size FROM pre_file WHERE uid=:uid AND lifecycle_status='active' GROUP BY type ORDER BY total_size DESC", [':uid' => $this->uid]);
        $byType = [];
        foreach ((array)$rows as $row) {
            $byType[] = [
                'type' => (string)($row['type'] ?? ''),
                'count' => intval($row['cnt'] ?? 0),
                'total_size' => intval($row['total_size'] ?? 0),
                'total_size_formatted' => size_format(intval($row['total_size'] ?? 0)),
            ];
        }
        return [
            'total_used_bytes' => $resource['storage_used'],
            'total_used_formatted' => $resource['storage_used_formatted'],
            'storage_total_bytes' => $resource['storage_total'],
            'storage_percentage' => $resource['storage_percentage'],
            'is_unlimited' => $resource['is_storage_unlimited'],
            'by_type' => $byType,
        ];
    }

    public function trafficLogs(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $days = cloud_api_int($params, 'days', 7);
        if ($days < 1) $days = 1;
        if ($days > 90) $days = 90;
        $since = date('Y-m-d H:i:s', time() - $days * 86400);
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_traffic_log WHERE owner_uid=:uid AND created_at>=:since", [':uid' => $this->uid, ':since' => $since]));
        $rows = $this->db->getAll("SELECT * FROM pre_traffic_log WHERE owner_uid=:uid AND created_at>=:since ORDER BY id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid, ':since' => $since]);
        $list = [];
        foreach ((array)$rows as $row) {
            $list[] = [
                'id' => intval($row['id'] ?? 0),
                'file_id' => intval($row['file_id'] ?? 0),
                'file_name' => (string)($row['file_name'] ?? ''),
                'file_size' => intval($row['file_size'] ?? 0),
                'file_type' => (string)($row['file_type'] ?? ''),
                'access_type' => (string)($row['access_type'] ?? ''),
                'traffic_size' => intval($row['traffic_size'] ?? 0),
                'traffic_size_formatted' => size_format(intval($row['traffic_size'] ?? 0)),
                'visitor_uid' => intval($row['visitor_uid'] ?? 0),
                'visitor_ip' => (string)($row['visitor_ip'] ?? ''),
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        return ['days' => $days, 'page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int)ceil($total / $limit), 'list' => $list];
    }

    public function redeem(array $params): array
    {
        $code = cloud_api_text($params, 'card_code', '');
        if ($code === '') cloud_api_fail('card_code 不能为空', -2);
        $result = redeem_card($code, $this->uid);
        if (($result['code'] ?? -1) !== 0) cloud_api_fail((string)($result['msg'] ?? '兑换失败'), -1);
        $data = [
            'storage_added' => intval($result['storage_added'] ?? 0),
            'storage_added_formatted' => intval($result['storage_added'] ?? 0) > 0 ? size_format(intval($result['storage_added'])) : '',
            'traffic_added' => intval($result['traffic_added'] ?? 0),
            'traffic_added_formatted' => intval($result['traffic_added'] ?? 0) > 0 ? size_format(intval($result['traffic_added'])) : '',
            'level_upgraded' => !empty($result['level_upgraded']),
            'resource' => $this->info(),
        ];
        return $data;
    }

    public function redeemHistory(array $params): array
    {
        [$page, $limit, $offset] = cloud_api_pagination($params, 20, 100);
        $total = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_card WHERE used_uid=:uid AND status=1", [':uid' => $this->uid]));
        $rows = $this->db->getAll("SELECT * FROM pre_card WHERE used_uid=:uid AND status=1 ORDER BY used_time DESC, id DESC LIMIT {$offset},{$limit}", [':uid' => $this->uid]);
        $list = [];
        foreach ((array)$rows as $row) {
            $list[] = [
                'card_code' => (string)$row['card_code'],
                'card_type' => (string)$row['card_type'],
                'storage_quota' => intval($row['storage_quota']),
                'traffic_quota' => intval($row['traffic_quota']),
                'used_time' => $row['used_time'] ?? null,
                'expire_time' => $row['expire_time'] ?? null,
            ];
        }
        return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_page' => (int)ceil($total / $limit), 'list' => $list];
    }
}

class CloudApiMessages
{
    private $db;
    private $uid;

    public function __construct($db, int $uid)
    {
        $this->db = $db;
        $this->uid = $uid;
    }

    public function conversations(): array
    {
        $list = marketplace_user_conversations($this->db, $this->uid);
        return ['unread_total' => marketplace_unread_messages($this->uid), 'list' => $list];
    }

    private function lookup(int $id): array
    {
        if ($id <= 0) cloud_api_fail('conversation_id 不能为空', -2);
        $lookup = marketplace_get_thread_for_user($this->db, $id, $this->uid);
        if (empty($lookup['ok'])) cloud_api_fail((string)($lookup['msg'] ?? '会话不存在或已删除'), -6);
        return $lookup;
    }

    private function formatThread(array $lookup): array
    {
        $rootId = intval($lookup['root']['id']);
        $messages = [];
        foreach ($lookup['thread'] as $row) {
            $role = (string)($row['sender_role'] ?? 'user');
            if ($role !== 'admin' && $role !== 'system') $role = 'user';
            $messages[] = [
                'id' => intval($row['id']),
                'role' => $role,
                'title' => (string)($row['title'] ?? ''),
                'content' => (string)($row['content'] ?? ''),
                'reply_to' => $row['reply_to'] !== null ? intval($row['reply_to']) : null,
                'is_read' => intval($row['is_read'] ?? 0),
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        return [
            'conversation_id' => $rootId,
            'title' => marketplace_clean_message_title((string)($lookup['root']['title'] ?? '')),
            'messages' => $messages,
        ];
    }

    private function markThreadRead(array $lookup): int
    {
        $ids = [];
        foreach ($lookup['thread'] as $row) {
            if ($row['recipient_role'] === 'user' && intval($row['recipient_uid']) === $this->uid && intval($row['is_read']) === 0) {
                $ids[] = intval($row['id']);
            }
        }
        if (!$ids) return 0;
        $marks = [];
        $bind = [];
        foreach ($ids as $i => $id) {
            $marks[] = ':id' . $i;
            $bind[':id' . $i] = $id;
        }
        $this->db->exec("UPDATE pre_user_message SET is_read=1 WHERE id IN (" . implode(',', $marks) . ")", $bind);
        return count($ids);
    }

    public function thread(array $params): array
    {
        $id = cloud_api_int($params, 'conversation_id', 0);
        $lookup = $this->lookup($id);
        $this->markThreadRead($lookup);
        $fresh = marketplace_get_thread_for_user($this->db, $id, $this->uid);
        if (empty($fresh['ok'])) $fresh = $lookup;
        return $this->formatThread($fresh);
    }

    public function markRead(array $params): array
    {
        $id = cloud_api_int($params, 'conversation_id', 0);
        $lookup = $this->lookup($id);
        $updated = $this->markThreadRead($lookup);
        return ['conversation_id' => intval($lookup['root']['id']), 'marked' => $updated];
    }

    public function send(array $params): array
    {
        $subject = trim(cloud_api_text($params, 'subject', ''));
        $content = isset($params['content']) && !is_array($params['content']) && !is_object($params['content']) ? trim((string)$params['content']) : '';
        if ($subject === '' || $content === '') cloud_api_fail('subject 和 content 不能为空', -2);
        if (mb_strlen($subject, 'UTF-8') > 100) cloud_api_fail('subject 不能超过 100 个字符', -2);
        if (mb_strlen($content, 'UTF-8') > 2000) cloud_api_fail('content 不能超过 2000 个字符', -2);
        $verifyPayload = isset($params['verify_payload']) ? $params['verify_payload'] : (isset($params['turnstile_token']) ? $params['turnstile_token'] : '');
        $rate = marketplace_check_user_message_rate($this->uid, $verifyPayload);
        if (empty($rate['allowed'])) cloud_api_fail((string)$rate['msg'], -7);
        $cleanSubject = mb_substr(marketplace_clean_message_title($subject), 0, 100, 'UTF-8');
        $newId = marketplace_add_message_id(0, 'admin', $cleanSubject, $content, 'user', $this->uid, null);
        if ($newId <= 0) cloud_api_fail('发送失败，请稍后重试', -9);
        return ['conversation_id' => $newId, 'message_id' => $newId];
    }

    public function reply(array $params): array
    {
        $id = cloud_api_int($params, 'conversation_id', 0);
        $content = isset($params['content']) && !is_array($params['content']) && !is_object($params['content']) ? trim((string)$params['content']) : '';
        if ($content === '') cloud_api_fail('content 不能为空', -2);
        if (mb_strlen($content, 'UTF-8') > 2000) cloud_api_fail('content 不能超过 2000 个字符', -2);
        $verifyPayload = isset($params['verify_payload']) ? $params['verify_payload'] : (isset($params['turnstile_token']) ? $params['turnstile_token'] : '');
        $rate = marketplace_check_user_message_rate($this->uid, $verifyPayload);
        if (empty($rate['allowed'])) cloud_api_fail((string)$rate['msg'], -7);
        $lookup = $this->lookup($id);
        $root = $lookup['root'];
        $rootId = intval($root['id']);
        $threadTitle = mb_substr(marketplace_clean_message_title((string)($root['title'] ?? '')), 0, 180, 'UTF-8');
        if ($threadTitle === '') $threadTitle = '消息';
        $newId = marketplace_add_message_id(0, 'admin', $threadTitle, $content, 'user', $this->uid, $rootId);
        if ($newId <= 0) cloud_api_fail('回复失败，请稍后重试', -9);
        $this->markThreadRead($lookup);
        return ['conversation_id' => $rootId, 'message_id' => $newId];
    }

    public function delete(array $params): array
    {
        $id = cloud_api_int($params, 'conversation_id', 0);
        if ($id <= 0) cloud_api_fail('conversation_id 不能为空', -2);
        $res = marketplace_delete_thread_for_user($this->db, $id, $this->uid);
        if (empty($res['ok'])) cloud_api_fail((string)($res['msg'] ?? '删除失败'), -1);
        return ['conversation_id' => intval($res['root_id'] ?? $id), 'deleted' => true];
    }

    public function unread(): array
    {
        return ['unread' => marketplace_unread_messages($this->uid)];
    }

    public function announcements(array $params): array
    {
        $rows = $this->db->getAll("SELECT * FROM pre_user_announcement WHERE status=1 AND (start_time IS NULL OR start_time <= NOW()) AND (end_time IS NULL OR end_time >= NOW()) ORDER BY sort DESC, id DESC LIMIT 50");
        $labels = [1 => '公告', 2 => '重要', 3 => '紧急'];
        $list = [];
        foreach ((array)$rows as $row) {
            $type = intval($row['type'] ?? 1);
            $list[] = [
                'id' => intval($row['id']),
                'title' => (string)($row['title'] ?? ''),
                'content' => (string)($row['content'] ?? ''),
                'type' => $type,
                'type_label' => $labels[$type] ?? '公告',
                'sort' => intval($row['sort'] ?? 0),
                'start_time' => $row['start_time'] ?? null,
                'end_time' => $row['end_time'] ?? null,
                'create_time' => $row['create_time'] ?? null,
                'update_time' => $row['update_time'] ?? null,
            ];
        }
        return ['list' => $list];
    }
}
