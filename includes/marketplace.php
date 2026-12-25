<?php



if (!defined('IN_CRONLITE')) exit();

function marketplace_install_schema() {
    global $DB;
    $queries = [
        "CREATE TABLE IF NOT EXISTS pre_shop_product (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(120) NOT NULL,
            description text NULL,
            product_type varchar(20) NOT NULL DEFAULT 'storage',
            storage_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            traffic_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            price decimal(10,2) NOT NULL DEFAULT 0.00,
            sort int(11) NOT NULL DEFAULT 0,
            status tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id), KEY status_sort (status, sort)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='配额商城商品'",
        "CREATE TABLE IF NOT EXISTS pre_shop_order (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_no varchar(40) NOT NULL,
            uid int(11) unsigned NOT NULL,
            product_id bigint(20) unsigned NOT NULL,
            product_title varchar(120) NOT NULL,
            product_type varchar(20) NOT NULL,
            storage_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            traffic_quota bigint(20) unsigned NOT NULL DEFAULT 0,
            amount decimal(10,2) NOT NULL DEFAULT 0.00,
            payment_type varchar(20) NOT NULL,
            payment_method varchar(20) DEFAULT NULL,
            status varchar(30) NOT NULL DEFAULT 'pending_payment',
            epay_trade_no varchar(100) DEFAULT NULL,
            reject_reason varchar(500) DEFAULT NULL,
            reviewed_by varchar(100) DEFAULT NULL,
            reviewed_at datetime DEFAULT NULL,
            delay_email_sent_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            paid_at datetime DEFAULT NULL,
            PRIMARY KEY (id), UNIQUE KEY order_no (order_no), KEY uid_created (uid, created_at), KEY status_created (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='配额商城订单'",
        "CREATE TABLE IF NOT EXISTS pre_user_message (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            recipient_uid int(11) unsigned NOT NULL DEFAULT 0,
            recipient_role varchar(20) NOT NULL DEFAULT 'user',
            sender_uid int(11) unsigned NOT NULL DEFAULT 0,
            sender_role varchar(20) NOT NULL DEFAULT 'system',
            title varchar(180) NOT NULL,
            content text NOT NULL,
            reply_to bigint(20) unsigned DEFAULT NULL,
            is_read tinyint(1) NOT NULL DEFAULT 0,
            is_deleted tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY (id), KEY recipient_box (recipient_role, recipient_uid, is_deleted, created_at), KEY reply_to (reply_to)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户站内信'"
    ];
    foreach ($queries as $sql) { $DB->exec($sql); }
}

function marketplace_base_url() {
    $https = is_https() ? 'https' : 'http';
    $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    if (preg_match('#/(user|admin|pay)$#', rtrim($path, '/'))) $path = str_replace('\\', '/', dirname($path));
    $path = rtrim($path, '/');
    if ($path === '.') $path = '';
    return $https . '://' . $_SERVER['HTTP_HOST'] . ($path ? $path : '') . '/';
}
function marketplace_setting($key, $default = '') {
    global $conf;
    $name = 'shop_' . $key;
    return isset($conf[$name]) ? $conf[$name] : $default;
}
function marketplace_save_setting($key, $value) {
    global $conf;
    $conf['shop_' . $key] = $value;
    return saveSetting('shop_' . $key, $value);
}
function marketplace_payment_labels() {
    return ['alipay' => '支付宝', 'wxpay' => '微信支付', 'qqpay' => 'QQ支付'];
}
function marketplace_order_status_label($status) {
    $labels = ['pending_payment'=>'等待支付','pending_review'=>'待人工审核','paid'=>'已完成','rejected'=>'审核不通过','cancelled'=>'已取消'];
    return isset($labels[$status]) ? $labels[$status] : $status;
}
function marketplace_quota_text($bytes) { return intval($bytes) > 0 ? size_format(intval($bytes)) : ''; }
function marketplace_add_message($recipientUid, $recipientRole, $title, $content, $senderRole = 'system', $senderUid = 0, $replyTo = null) {
    global $DB;
    return $DB->exec("INSERT INTO pre_user_message (recipient_uid,recipient_role,sender_uid,sender_role,title,content,reply_to,is_read,is_deleted,created_at) VALUES (:recipient_uid,:recipient_role,:sender_uid,:sender_role,:title,:content,:reply_to,0,0,NOW())", [
        ':recipient_uid'=>intval($recipientUid), ':recipient_role'=>$recipientRole, ':sender_uid'=>intval($senderUid), ':sender_role'=>$senderRole,
        ':title'=>$title, ':content'=>$content, ':reply_to'=>$replyTo
    ]);
}
function marketplace_add_message_id($recipientUid, $recipientRole, $title, $content, $senderRole = 'system', $senderUid = 0, $replyTo = null) {
    global $DB;
    if (marketplace_add_message($recipientUid, $recipientRole, $title, $content, $senderRole, $senderUid, $replyTo) === false) return 0;
    return intval($DB->lastInsertId());
}
function marketplace_message_rate_limit() {
    global $conf;
    $raw = isset($conf['message_rate_limit']) ? trim((string)$conf['message_rate_limit']) : '';
    if ($raw === '') return 3;
    $limit = intval($raw);
    return $limit > 0 ? $limit : 0;
}
function marketplace_user_recent_message_count($uid) {
    global $DB;
    return intval($DB->getColumn("SELECT COUNT(*) FROM pre_user_message WHERE sender_uid=:uid AND sender_role='user' AND recipient_role='admin' AND created_at>DATE_SUB(NOW(), INTERVAL 1 MINUTE)", [':uid' => intval($uid)]));
}
function marketplace_check_user_message_rate($uid, $verifyPayload = '') {
    $limit = marketplace_message_rate_limit();
    if ($limit <= 0) return ['allowed' => true];
    if (marketplace_user_recent_message_count($uid) < $limit) return ['allowed' => true];
    if (!human_verify_enabled()) {
        return ['allowed' => false, 'code' => 'rate_limited', 'msg' => '发送过于频繁，请稍后再试。'];
    }
    if (!human_verify_verify($verifyPayload, 'message')) {
        return ['allowed' => false, 'code' => 'verify_required', 'msg' => '请完成人机验证后继续发送。'];
    }
    return ['allowed' => true];
}
function marketplace_admin_avatar_info() {
    global $conf;
    $qq = trim((string)($conf['admin_qq'] ?? ''));
    if (!preg_match('/^\d{5,12}$/', $qq)) {
        $qq = '';
    }
    return [
        'qq' => $qq,
        'url' => $qq !== '' ? 'https://q1.qlogo.cn/g?b=qq&nk=' . $qq . '&s=100' : '',
        'char' => '管',
    ];
}
function marketplace_admin_avatar_url() {
    $info = marketplace_admin_avatar_info();
    return $info['url'];
}
function marketplace_clean_message_title($title) {
    $text = trim((string)$title);
    for ($i = 0; $i < 10; $i++) {
        $clean = preg_replace('/^(?:(?:管理员|用户|系统)(?:回复|消息|通知)?|回复管理员)\s*[:：]\s*/u', '', $text, 1);
        if ($clean === null || $clean === $text) break;
        $text = trim($clean);
    }
    return $text !== '' ? $text : '消息';
}
function marketplace_message_belongs_to_user(array $message, int $uid): bool {
    $uid = intval($uid);
    if ($uid <= 0) return false;
    if (($message['sender_role'] ?? '') === 'user' && intval($message['sender_uid'] ?? 0) === $uid) return true;
    return intval($message['recipient_uid'] ?? 0) === $uid;
}
function marketplace_find_message_root($DB, $message) {
    $root = $message;
    $visited = [];
    while (!empty($root['reply_to']) && count($visited) < 50) {
        $parentId = intval($root['reply_to']);
        if (isset($visited[$parentId])) break;
        $visited[$parentId] = true;
        $parent = $DB->getRow("SELECT * FROM pre_user_message WHERE id=:id LIMIT 1", [':id' => $parentId]);
        if (!$parent) break;
        $root = $parent;
    }
    return $root;
}
function marketplace_resolve_message_root($DB, int $messageId): ?array {
    if ($messageId <= 0) return null;
    $message = $DB->getRow("SELECT * FROM pre_user_message WHERE id=:id LIMIT 1", [':id' => $messageId]);
    if (!$message) return null;
    return marketplace_find_message_root($DB, $message);
}
function marketplace_collect_message_thread($DB, $rootId, $uid, $includeDeleted = false) {
    $uid = intval($uid);
    $rootId = intval($rootId);
    $root = $DB->getRow("SELECT * FROM pre_user_message WHERE id=:id LIMIT 1", [':id' => $rootId]);
    if (!$root) return [];
    if (!marketplace_message_belongs_to_user($root, $uid)) return [];
    if (!$includeDeleted && intval($root['is_deleted']) !== 0) return [];
    $thread = [];
    if ($includeDeleted || intval($root['is_deleted']) === 0) {
        $thread[] = $root;
    }
    $visited = [$rootId => true];
    $frontier = [$rootId];
    for ($depth = 0; $depth < 50 && $frontier; $depth++) {
        $next = [];
        foreach ($frontier as $parentId) {
            $children = $DB->getAll("SELECT * FROM pre_user_message WHERE reply_to=:id ORDER BY id ASC", [':id' => $parentId]);
            if (!$children) continue;
            foreach ($children as $child) {
                $childId = intval($child['id']);
                if (isset($visited[$childId])) continue;
                if (!marketplace_message_belongs_to_user($child, $uid)) continue;
                $visited[$childId] = true;
                if ($includeDeleted || intval($child['is_deleted']) === 0) {
                    $thread[] = $child;
                }
                $next[] = $childId;
            }
        }
        $frontier = $next;
    }
    usort($thread, function ($a, $b) {
        return intval($a['id']) <=> intval($b['id']);
    });
    return $thread;
}
function marketplace_message_preview(string $content): string {
    $normalized = preg_replace('/\s+/u', ' ', trim($content));
    return $normalized !== null && $normalized !== '' ? $normalized : '（空消息）';
}
function marketplace_format_message_date(string $datetime): string {
    $ts = strtotime($datetime);
    return $ts !== false ? date('Y-m-d', $ts) : mb_substr(trim($datetime), 0, 10, 'UTF-8');
}
function marketplace_format_message_time(string $datetime): string {
    $ts = strtotime($datetime);
    return $ts !== false ? date('Y-m-d H:i', $ts) : trim($datetime);
}
function marketplace_get_thread_for_user($DB, int $messageId, int $uid, bool $includeDeleted = false): array {
    $root = marketplace_resolve_message_root($DB, $messageId);
    if (!$root || !marketplace_message_belongs_to_user($root, $uid)) {
        return ['ok' => false, 'code' => 'not_found', 'msg' => '对话不存在或已删除。'];
    }
    if (!$includeDeleted && intval($root['is_deleted']) !== 0) {
        return ['ok' => false, 'code' => 'deleted', 'msg' => '该对话已被删除。', 'root' => $root];
    }
    $thread = marketplace_collect_message_thread($DB, intval($root['id']), $uid, $includeDeleted);
    if (!$thread) {
        $deleted = intval($root['is_deleted']) !== 0;
        return ['ok' => false, 'code' => $deleted ? 'deleted' : 'not_found', 'msg' => $deleted ? '该对话已被删除。' : '对话不存在或已删除。', 'root' => $root];
    }
    return ['ok' => true, 'root' => $root, 'thread' => $thread];
}
function marketplace_delete_thread_for_user($DB, int $messageId, int $uid): array {
    $root = marketplace_resolve_message_root($DB, $messageId);
    if (!$root || !marketplace_message_belongs_to_user($root, $uid)) {
        return ['ok' => false, 'code' => 'not_found', 'msg' => '对话不存在或已删除。'];
    }
    $thread = marketplace_collect_message_thread($DB, intval($root['id']), $uid, true);
    $ids = [];
    foreach ($thread as $row) $ids[] = intval($row['id']);
    if (!$ids) $ids[] = intval($root['id']);
    $idSql = implode(',', array_map('intval', $ids));
    if ($DB->exec("UPDATE pre_user_message SET is_deleted=1 WHERE id IN ({$idSql})") === false) {
        return ['ok' => false, 'code' => 'error', 'msg' => '删除失败，请稍后重试。'];
    }
    return ['ok' => true, 'root_id' => intval($root['id'])];
}
function marketplace_user_conversations($DB, int $uid): array {
    $uid = intval($uid);
    if ($uid <= 0) return [];
    $rows = $DB->getAll(
        "SELECT * FROM pre_user_message WHERE is_deleted=0 AND (recipient_uid=:uid OR (sender_role='user' AND sender_uid=:uid)) ORDER BY id DESC LIMIT 500",
        [':uid' => $uid]
    );
    $rootIds = [];
    foreach ($rows as $row) {
        $root = marketplace_find_message_root($DB, $row);
        if (intval($root['is_deleted']) !== 0) continue;
        if (!marketplace_message_belongs_to_user($root, $uid)) continue;
        $rootIds[intval($root['id'])] = true;
    }
    $adminAvatar = marketplace_admin_avatar_info();
    $conversations = [];
    foreach (array_keys($rootIds) as $rootId) {
        $thread = marketplace_collect_message_thread($DB, $rootId, $uid, false);
        if (!$thread) continue;
        $root = $thread[0];
        $latest = $thread[count($thread) - 1];
        $unread = false;
        foreach ($thread as $message) {
            if ($message['recipient_role'] === 'user' && intval($message['recipient_uid']) === $uid && !$message['is_read']) {
                $unread = true;
                break;
            }
        }
        $conversations[$rootId] = [
            'id' => intval($rootId),
            'title' => marketplace_clean_message_title($root['title'] ?? ''),
            'preview' => marketplace_message_preview((string)($latest['content'] ?? '')),
            'date' => marketplace_format_message_date((string)($latest['created_at'] ?? '')),
            'full_time' => marketplace_format_message_time((string)($latest['created_at'] ?? '')),
            'latest_id' => intval($latest['id']),
            'unread' => $unread,
            'avatar_url' => (string)($adminAvatar['url'] ?? ''),
            'avatar_char' => (string)($adminAvatar['char'] ?? '管'),
        ];
    }
    $conversations = array_values($conversations);
    usort($conversations, function ($a, $b) {
        return intval($b['latest_id']) <=> intval($a['latest_id']);
    });
    return $conversations;
}
function marketplace_admin_display_name(array $row): string {
    $nickname = trim((string)($row['nickname'] ?? ''));
    if ($nickname !== '') return $nickname;
    $username = trim((string)($row['username'] ?? ''));
    return $username !== '' ? $username : '未知用户';
}
function marketplace_admin_conversations($DB): array {
    $messages = $DB->getAll(
        "SELECT m.*, u.username, u.nickname, u.faceimg FROM pre_user_message m LEFT JOIN pre_user u ON u.uid = IF(m.sender_role='user', m.sender_uid, m.recipient_uid) WHERE m.recipient_role='admin' AND m.is_deleted=0 ORDER BY m.id DESC LIMIT 500"
    );
    $roots = [];
    foreach ($messages as $message) {
        $root = marketplace_resolve_message_root($DB, intval($message['id']));
        if (!$root || intval($root['is_deleted']) !== 0) continue;
        $userId = intval($root['sender_role'] === 'user' ? $root['sender_uid'] : $root['recipient_uid']);
        if ($userId <= 0 || !marketplace_message_belongs_to_user($root, $userId)) continue;
        $rootId = intval($root['id']);
        if (!isset($roots[$rootId])) {
            $roots[$rootId] = ['root' => $root, 'user' => $message, 'uid' => $userId];
        }
    }
    $conversations = [];
    foreach ($roots as $rootId => $entry) {
        $userId = intval($entry['uid']);
        $thread = marketplace_collect_message_thread($DB, $rootId, $userId, false);
        if (!$thread) continue;
        $hasAdmin = false;
        foreach ($thread as $message) {
            if ($message['recipient_role'] === 'admin') {
                $hasAdmin = true;
                break;
            }
        }
        if (!$hasAdmin) continue;
        $userMeta = $entry['user'];
        $displayName = marketplace_admin_display_name($userMeta);
        $latest = $thread[0];
        $latestUser = $thread[0];
        $unread = false;
        $count = 0;
        $searchParts = [$displayName, (string)($userMeta['username'] ?? ''), (string)$userId];
        foreach ($thread as $message) {
            $messageId = intval($message['id']);
            if ($messageId > intval($latest['id'])) $latest = $message;
            if ($message['recipient_role'] === 'admin') {
                $count++;
                if ($messageId > intval($latestUser['id'])) $latestUser = $message;
                if (!$message['is_read']) $unread = true;
            }
            $searchParts[] = (string)($message['title'] ?? '');
            $searchParts[] = (string)($message['content'] ?? '');
        }
        $conversations[] = [
            'id' => intval($rootId),
            'latest_user' => $latestUser,
            'latest' => $latest,
            'username' => (string)($userMeta['username'] ?? ''),
            'nickname' => (string)($userMeta['nickname'] ?? ''),
            'display_name' => $displayName,
            'faceimg' => (string)($userMeta['faceimg'] ?? ''),
            'uid' => $userId,
            'unread' => $unread,
            'count' => $count,
            'search_parts' => $searchParts,
        ];
    }
    usort($conversations, function ($a, $b) {
        return intval($b['latest']['id']) <=> intval($a['latest']['id']);
    });
    return $conversations;
}
function marketplace_find_admin_conversation(array $conversations, int $lookupId): ?array {
    foreach ($conversations as $conversation) {
        if (intval($conversation['id']) === $lookupId || intval($conversation['latest_user']['id']) === $lookupId) {
            return $conversation;
        }
    }
    return null;
}
function marketplace_admin_thread($DB, int $messageId): array {
    $root = marketplace_resolve_message_root($DB, $messageId);
    if (!$root) return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
    $userId = intval($root['sender_role'] === 'user' ? $root['sender_uid'] : $root['recipient_uid']);
    $all = $userId > 0 ? marketplace_collect_message_thread($DB, intval($root['id']), $userId, true) : [];
    $hasAdmin = false;
    foreach ($all as $row) {
        if ($row['recipient_role'] === 'admin') {
            $hasAdmin = true;
            break;
        }
    }
    if ($userId <= 0 || !$all || !$hasAdmin) return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
    if (intval($root['is_deleted']) !== 0) return ['ok' => false, 'code' => 'deleted', 'msg' => '该对话已删除。'];
    $thread = [];
    foreach ($all as $row) {
        if (intval($row['is_deleted']) === 0) $thread[] = $row;
    }
    if (!$thread) return ['ok' => false, 'code' => 'deleted', 'msg' => '该对话已删除。'];
    return ['ok' => true, 'root' => $root, 'thread' => $thread, 'uid' => $userId];
}
function marketplace_delete_admin_thread($DB, int $messageId): array {
    $root = marketplace_resolve_message_root($DB, $messageId);
    if (!$root) return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
    $userId = intval($root['sender_role'] === 'user' ? $root['sender_uid'] : $root['recipient_uid']);
    $all = $userId > 0 ? marketplace_collect_message_thread($DB, intval($root['id']), $userId, true) : [];
    $hasAdmin = false;
    foreach ($all as $row) {
        if ($row['recipient_role'] === 'admin') {
            $hasAdmin = true;
            break;
        }
    }
    if ($userId <= 0 || !$all || !$hasAdmin) return ['ok' => false, 'code' => 'not_found', 'msg' => '会话不存在或已删除。'];
    $ids = [];
    foreach ($all as $row) $ids[] = intval($row['id']);
    $idSql = implode(',', array_map('intval', $ids));
    if ($DB->exec("UPDATE pre_user_message SET is_deleted=1 WHERE id IN ({$idSql})") === false) {
        return ['ok' => false, 'code' => 'error', 'msg' => '删除失败，请稍后重试。'];
    }
    return ['ok' => true, 'root_id' => intval($root['id']), 'uid' => $userId];
}
function marketplace_normalize_message_threads() {
    global $DB;
    $rows = $DB->getAll("SELECT * FROM pre_user_message WHERE is_deleted=1");
    if (!$rows) return;
    $roots = [];
    foreach ($rows as $row) {
        $root = marketplace_find_message_root($DB, $row);
        $roots[intval($root['id'])] = true;
    }
    foreach (array_keys($roots) as $rootId) {
        $visited = [$rootId => true];
        $queue = [$rootId];
        $ids = [];
        while ($queue) {
            $current = array_shift($queue);
            $ids[] = intval($current);
            $children = $DB->getAll("SELECT id FROM pre_user_message WHERE reply_to=:id", [':id' => $current]);
            foreach ($children as $child) {
                $childId = intval($child['id']);
                if (isset($visited[$childId])) continue;
                $visited[$childId] = true;
                $queue[] = $childId;
            }
        }
        if (!$ids) continue;
        $idSql = implode(',', array_map('intval', $ids));
        $DB->exec("UPDATE pre_user_message SET is_deleted=1 WHERE id IN ({$idSql})");
    }
}
function marketplace_send_email($to, $subject, $html) {
    if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    try { $sender = new \lib\EmailSender(); return $sender->send($to, $subject, $html, strip_tags($html)); } catch (Exception $e) { return false; }
}
function marketplace_order_email($order, $kind, $reason = '') {
    global $DB, $conf;
    $user = $DB->getRow("SELECT username,email FROM pre_user WHERE uid=:uid LIMIT 1", [':uid'=>$order['uid']]);
    if (!$user || empty($user['email'])) return false;
    $site = htmlspecialchars($conf['title']);
    if ($kind === 'paid') {
        $subject = '订单已完成 - ' . $conf['title'];
        $body = '<p>您好，您的订单 <b>'.htmlspecialchars($order['order_no']).'</b> 已审核通过，配额已到账。</p>';
    } else {
        $subject = '订单审核未通过 - ' . $conf['title'];
        $body = '<p>您好，订单 <b>'.htmlspecialchars($order['order_no']).'</b> 未通过审核。</p><p>原因：'.nl2br(htmlspecialchars($reason)).'</p>';
    }
    return marketplace_send_email($user['email'], $subject, '<h2>'.$site.'</h2>'.$body);
}
function marketplace_create_order($uid, $product, $paymentType, $paymentMethod) {
    global $DB;
    if (!in_array($paymentType, ['epay','delay','wallet'], true)) return false;
    $orderNo = 'Q' . date('YmdHis') . strtoupper(substr(md5(uniqid((string)$uid, true)), 0, 8));
    $status = 'pending_payment';
    $ok = $DB->exec("INSERT INTO pre_shop_order (order_no,uid,product_id,product_title,product_type,storage_quota,traffic_quota,amount,payment_type,payment_method,status,created_at) VALUES (:order_no,:uid,:product_id,:product_title,:product_type,:storage_quota,:traffic_quota,:amount,:payment_type,:payment_method,:status,NOW())", [
        ':order_no'=>$orderNo, ':uid'=>intval($uid), ':product_id'=>intval($product['id']), ':product_title'=>$product['title'], ':product_type'=>$product['product_type'],
        ':storage_quota'=>intval($product['storage_quota']), ':traffic_quota'=>intval($product['traffic_quota']), ':amount'=>$product['price'],
        ':payment_type'=>$paymentType, ':payment_method'=>$paymentMethod, ':status'=>$status
    ]);
    if (!$ok) return false;
    return $DB->getRow("SELECT * FROM pre_shop_order WHERE order_no=:order_no LIMIT 1", [':order_no'=>$orderNo]);
}
function marketplace_wallet_pay_product($uid, $product) {
    global $DB;
    $uid = intval($uid);
    if (!$DB->beginTransaction()) return ['code'=>-1,'msg'=>'无法开启钱包事务'];
    try {
        social_wallet_ensure($uid);
        $wallet = $DB->getRow("SELECT balance FROM pre_wallet_account WHERE uid=:uid FOR UPDATE", [':uid'=>$uid]);
        $amount = round((float)$product['price'], 2);
        if (!$wallet || (float)$wallet['balance'] < $amount) throw new Exception('钱包余额不足');

        $order = marketplace_create_order($uid, $product, 'wallet', null);
        if (!$order) throw new Exception('订单创建失败');
        $balanceAfter = round((float)$wallet['balance'] - $amount, 2);
        if ($DB->exec("UPDATE pre_wallet_account SET balance=:balance,updated_at=NOW() WHERE uid=:uid", [':balance'=>$balanceAfter, ':uid'=>$uid]) === false) throw new Exception('钱包扣款失败');
        social_wallet_add_ledger($uid, 'out', 'shop_purchase', $amount, $balanceAfter, null, 'shop_order', intval($order['id']), '购买：'.$product['title']);

        $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE", [':uid'=>$uid]);
        if (!$user) throw new Exception('用户不存在');
        $updates = []; $params = [':uid'=>$uid]; $now = time();
        if (intval($order['storage_quota']) > 0) {
            $current = (!empty($user['u_storage_expire']) && strtotime($user['u_storage_expire']) < $now) ? 0 : intval($user['u_storage_quota']);
            $updates[] = 'u_storage_quota=:storage_quota'; $updates[] = 'u_storage_expire=NULL';
            $params[':storage_quota'] = $current + intval($order['storage_quota']);
        }
        if (intval($order['traffic_quota']) > 0) {
            $current = (!empty($user['u_traffic_expire']) && strtotime($user['u_traffic_expire']) < $now) ? 0 : intval($user['u_traffic_quota']);
            $updates[] = 'u_traffic_quota=:traffic_quota'; $updates[] = 'u_traffic_expire=NULL';
            $params[':traffic_quota'] = $current + intval($order['traffic_quota']);
        }
        if (!$updates) throw new Exception('订单没有可发放的配额');
        if ($DB->exec('UPDATE pre_user SET '.implode(',', $updates).' WHERE uid=:uid', $params) === false) throw new Exception('配额发放失败');
        if ($DB->exec("UPDATE pre_shop_order SET status='paid',reviewed_by='钱包支付',reviewed_at=NOW(),paid_at=NOW() WHERE id=:id", [':id'=>intval($order['id'])]) === false) throw new Exception('订单状态更新失败');
        $DB->commit();
    } catch (Exception $e) {
        $DB->rollBack();
        return ['code'=>-1,'msg'=>$e->getMessage()];
    }
    marketplace_add_message($uid, 'user', '钱包支付成功', '订单号：'.$order['order_no']."\n\n已使用钱包余额支付 ¥".number_format($amount, 2).'，配额已到账。');
    return ['code'=>0,'msg'=>'钱包支付成功，配额已到账','order'=>$order];
}
function marketplace_apply_order($orderId, $reviewer = '管理员') {
    global $DB;
    if (!$DB->beginTransaction()) return ['code'=>-1,'msg'=>'无法开启订单事务'];
    try {
        $order = $DB->getRow("SELECT * FROM pre_shop_order WHERE id=:id FOR UPDATE", [':id'=>intval($orderId)]);
        if (!$order) throw new Exception('订单不存在');
        if (!in_array($order['status'], ['pending_payment','pending_review'], true)) throw new Exception('订单当前不能审核');
        $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid FOR UPDATE", [':uid'=>intval($order['uid'])]);
        if (!$user) throw new Exception('用户不存在');
        $updates = []; $params = [':uid'=>intval($order['uid'])];
        $now = time();
        if (intval($order['storage_quota']) > 0) {
            $current = (!empty($user['u_storage_expire']) && strtotime($user['u_storage_expire']) < $now) ? 0 : intval($user['u_storage_quota']);
            $updates[] = 'u_storage_quota=:storage_quota'; $updates[] = 'u_storage_expire=NULL';
            $params[':storage_quota'] = $current + intval($order['storage_quota']);
        }
        if (intval($order['traffic_quota']) > 0) {
            $current = (!empty($user['u_traffic_expire']) && strtotime($user['u_traffic_expire']) < $now) ? 0 : intval($user['u_traffic_quota']);
            $updates[] = 'u_traffic_quota=:traffic_quota'; $updates[] = 'u_traffic_expire=NULL';
            $params[':traffic_quota'] = $current + intval($order['traffic_quota']);
        }
        if (empty($updates)) throw new Exception('订单没有可发放的配额');
        if ($DB->exec('UPDATE pre_user SET '.implode(',', $updates).' WHERE uid=:uid', $params) === false) throw new Exception('配额发放失败');
        if ($DB->exec("UPDATE pre_shop_order SET status='paid',reviewed_by=:reviewed_by,reviewed_at=NOW(),paid_at=NOW() WHERE id=:id", [':reviewed_by'=>$reviewer, ':id'=>intval($orderId)]) === false) throw new Exception('订单状态更新失败');
        $DB->commit();
    } catch (Exception $e) {
        $DB->rollBack(); return ['code'=>-1,'msg'=>$e->getMessage()];
    }
    $content = '订单号：'.$order['order_no']."\n\n您的订单已审核通过，配额已发放到账户。";
    marketplace_add_message($order['uid'], 'user', '订单审核通过', $content);
    marketplace_order_email($order, 'paid');
    return ['code'=>0,'msg'=>'订单已通过审核，配额已发放'];
}
function marketplace_reject_order($orderId, $reason, $reviewer = '管理员') {
    global $DB;
    $reason = trim($reason);
    if ($reason === '') return ['code'=>-1,'msg'=>'请填写不通过原因'];
    $order = $DB->getRow("SELECT * FROM pre_shop_order WHERE id=:id LIMIT 1", [':id'=>intval($orderId)]);
    if (!$order || $order['status'] !== 'pending_review') return ['code'=>-1,'msg'=>'订单当前不能拒绝'];
    if ($DB->exec("UPDATE pre_shop_order SET status='rejected',reject_reason=:reason,reviewed_by=:reviewed_by,reviewed_at=NOW() WHERE id=:id AND status='pending_review'", [':reason'=>$reason, ':reviewed_by'=>$reviewer, ':id'=>intval($orderId)]) === false) return ['code'=>-1,'msg'=>'订单处理失败'];
    marketplace_add_message($order['uid'], 'user', '订单审核未通过', '订单号：'.$order['order_no']."\n\n审核未通过原因：\n".$reason);
    marketplace_order_email($order, 'rejected', $reason);
    return ['code'=>0,'msg'=>'已拒绝订单，并已通知用户'];
}
function marketplace_epay_sign($params, $key) {
    ksort($params); $text = '';
    foreach ($params as $k=>$v) { if ($k !== 'sign' && $k !== 'sign_type' && $v !== '') $text .= $k.'='.$v.'&'; }
    return md5(rtrim($text, '&').$key);
}
function marketplace_epay_url($order) {
    $api = trim(marketplace_setting('epay_api'));
    $pid = trim(marketplace_setting('epay_pid'));
    $key = trim(marketplace_setting('epay_key'));
    if (!$api || !$pid || !$key) return false;
    $base = marketplace_base_url();
    $params = ['pid'=>$pid,'type'=>$order['payment_method'],'out_trade_no'=>$order['order_no'],'notify_url'=>$base.'pay/notify.php','return_url'=>$base.'user/shop.php?paid=1','name'=>$order['product_title'],'money'=>number_format($order['amount'], 2, '.', '')];
    $params['sign'] = marketplace_epay_sign($params, $key); $params['sign_type'] = 'MD5';
    return rtrim($api, '?') . (strpos($api, '?') === false ? '?' : '&') . http_build_query($params);
}
function marketplace_unread_messages($uid) {
    global $DB;
    return intval($DB->getColumn("SELECT COUNT(*) FROM pre_user_message WHERE recipient_role='user' AND recipient_uid=:uid AND is_deleted=0 AND is_read=0", [':uid'=>intval($uid)]));
}
?>