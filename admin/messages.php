<?php
include '../includes/common.php';

$isAjaxRequest = (isset($_GET['ajax']) && $_GET['ajax'] !== '') || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
if ($islogin != 1) {
    if ($isAjaxRequest) {
        header('Content-Type: application/json; charset=UTF-8');
        http_response_code(401);
        echo json_encode(['ok' => false, 'msg' => '登录状态已失效，请重新登录后重试。'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: login.php');
    exit;
}

function admin_msg_json(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

function admin_msg_display_name(array $row): string
{
    $nickname = trim((string)($row['nickname'] ?? ''));
    if ($nickname !== '') {
        return $nickname;
    }
    $username = trim((string)($row['username'] ?? ''));
    if ($username !== '') {
        return $username;
    }
    return '未知用户';
}

function admin_msg_avatar_url(?string $faceimg): string
{
    $default = '../assets/img/avatar.png';
    $url = trim((string)$faceimg);
    if ($url === '') {
        return $default;
    }
    if (stripos($url, 'avatar.png') !== false && stripos($url, 'assets/img/') !== false) {
        return $default;
    }
    if (preg_match('#^(https?://|//|/)#i', $url)) {
        return $url;
    }
    if (preg_match('#^(assets|uploads?|content|file)/#i', $url)) {
        return '../' . $url;
    }
    return $default;
}

function admin_msg_avatar_char(string $name): string
{
    $trimmed = trim($name);
    if ($trimmed === '') {
        return '用';
    }
    return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
}

function admin_msg_preview(string $content): string
{
    $normalized = preg_replace('/\s+/u', ' ', trim($content));
    return $normalized !== null && $normalized !== '' ? $normalized : '（空消息）';
}

function admin_msg_format_date(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts !== false) {
        return date('Y-m-d', $ts);
    }
    return mb_substr(trim($datetime), 0, 10, 'UTF-8');
}

function admin_msg_format_time(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts !== false) {
        return date('Y-m-d H:i', $ts);
    }
    return trim($datetime);
}

function admin_msg_serialize_thread(array $thread, array $conversation): array
{
    $items = [];
    $avatarUrl = (string)($conversation['avatar_url'] ?? '');
    $avatarChar = (string)($conversation['avatar_char'] ?? '用');
    $adminAvatar = marketplace_admin_avatar_info();
    foreach ($thread as $message) {
        $role = (string)($message['sender_role'] ?? 'user');
        $items[] = [
            'id' => intval($message['id']),
            'role' => $role,
            'content' => (string)($message['content'] ?? ''),
            'date' => admin_msg_format_date((string)($message['created_at'] ?? '')),
            'time' => admin_msg_format_time((string)($message['created_at'] ?? '')),
            'avatar_url' => $role === 'user' ? $avatarUrl : ($role === 'admin' ? $adminAvatar['url'] : ''),
            'avatar_char' => $role === 'user' ? $avatarChar : ($role === 'admin' ? $adminAvatar['char'] : '系'),
        ];
    }
    return $items;
}

function admin_msg_build_conversations($DB): array
{
    $conversations = marketplace_admin_conversations($DB);
    $adminAvatar = marketplace_admin_avatar_info();
    foreach ($conversations as &$item) {
        $item['avatar_url'] = admin_msg_avatar_url($item['faceimg'] ?? '');
        $item['avatar_char'] = admin_msg_avatar_char((string)$item['display_name']);
        $item['list_avatar_url'] = (string)$adminAvatar['url'];
        $item['list_avatar_char'] = (string)$adminAvatar['char'];
    }
    unset($item);
    return $conversations;
}

function admin_msg_find_conversation(array $conversations, int $lookupId): ?array
{
    return marketplace_find_admin_conversation($conversations, $lookupId);
}

function admin_msg_unread_count(array $conversations): int
{
    $total = 0;
    foreach ($conversations as $conversation) {
        if (!empty($conversation['unread'])) {
            $total++;
        }
    }
    return $total;
}

function admin_msg_list_payload(array $conversations): array
{
    $items = [];
    foreach ($conversations as $conversation) {
        $latest = $conversation['latest'];
        $items[] = [
            'id' => intval($conversation['id']),
            'display_name' => (string)$conversation['display_name'],
            'preview' => admin_msg_preview((string)($latest['content'] ?? '')),
            'date' => admin_msg_format_date((string)($latest['created_at'] ?? '')),
            'full_time' => admin_msg_format_time((string)($latest['created_at'] ?? '')),
            'unread' => !empty($conversation['unread']),
            'search' => mb_strtolower(implode(' ', $conversation['search_parts']), 'UTF-8'),
            'avatar_url' => (string)($conversation['list_avatar_url'] ?? ($conversation['avatar_url'] ?? '')),
            'avatar_char' => (string)($conversation['list_avatar_char'] ?? ($conversation['avatar_char'] ?? '用')),
        ];
    }
    return $items;
}

$title = '用户消息';
$flash = '';
$csrf = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = ($_POST['ajax'] ?? '') === '1';
    if (!checkRefererHost()) {
        $flash = '请求来源无效，请刷新页面后重试。';
        if ($isAjax) {
            admin_msg_json(['ok' => false, 'msg' => $flash], 403);
        }
    } elseif (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $flash = '请求已失效，请刷新页面后重试。';
        if ($isAjax) {
            admin_msg_json(['ok' => false, 'msg' => $flash], 403);
        }
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'reply') {
            $targetId = intval($_POST['id'] ?? 0);
            $text = trim($_POST['content'] ?? '');
            $lookup = marketplace_admin_thread($DB, $targetId);
            $target = $DB->getRow("SELECT * FROM pre_user_message WHERE id=:id AND recipient_role='admin' LIMIT 1", [':id' => $targetId]);
            if (!$lookup['ok']) {
                $flash = $lookup['msg'];
                if ($isAjax) {
                    admin_msg_json(['ok' => false, 'code' => $lookup['code'], 'msg' => $flash], 404);
                }
            } elseif (!$target || intval($target['is_deleted']) !== 0) {
                $flash = '该对话已删除。';
                if ($isAjax) {
                    admin_msg_json(['ok' => false, 'code' => 'deleted', 'msg' => $flash], 404);
                }
            } elseif ($target['sender_role'] !== 'user' || intval($target['sender_uid']) <= 0) {
                $flash = '该消息没有可回复的用户。';
                if ($isAjax) {
                    admin_msg_json(['ok' => false, 'msg' => $flash], 400);
                }
            } elseif ($text === '') {
                $flash = '回复内容不能为空。';
                if ($isAjax) {
                    admin_msg_json(['ok' => false, 'msg' => $flash], 400);
                }
            } elseif (mb_strlen($text, 'UTF-8') > 2000) {
                $flash = '回复内容不能超过 2000 个字符。';
                if ($isAjax) {
                    admin_msg_json(['ok' => false, 'msg' => $flash], 400);
                }
            } else {
                $userId = intval($target['sender_uid']);
                $rootId = intval($lookup['root']['id']);
                $replyTitle = mb_substr(marketplace_clean_message_title((string)$target['title']), 0, 80, 'UTF-8');
                marketplace_add_message($userId, 'user', $replyTitle, $text, 'admin', 0, intval($target['id']));
                $threadLookup = marketplace_get_thread_for_user($DB, $rootId, $userId);
                $thread = $threadLookup['ok'] ? $threadLookup['thread'] : $lookup['thread'];
                foreach ($thread as $msg) {
                    if ($msg['recipient_role'] === 'admin' && !$msg['is_read']) {
                        $DB->exec('UPDATE pre_user_message SET is_read=1 WHERE id=:id', [':id' => $msg['id']]);
                    }
                }
                if ($isAjax) {
                    $conversations = admin_msg_build_conversations($DB);
                    $updated = admin_msg_find_conversation($conversations, $rootId);
                    $conversationMeta = $updated ?: [
                        'display_name' => '用户',
                        'avatar_url' => '',
                        'avatar_char' => '用',
                    ];
                    admin_msg_json([
                        'ok' => true,
                        'msg' => '回复已发送。',
                        'conversation_id' => $rootId,
                        'reply_target_id' => $updated ? intval($updated['latest_user']['id']) : $targetId,
                        'preview' => admin_msg_preview($text),
                        'date' => date('Y-m-d'),
                        'full_time' => date('Y-m-d H:i'),
                        'messages' => admin_msg_serialize_thread($thread, $conversationMeta),
                        'unread_count' => admin_msg_unread_count($conversations),
                    ]);
                }
                header('Location: messages.php?id=' . $rootId . '&sent=1');
                exit;
            }
        } elseif ($action === 'delete') {
            $id = intval($_POST['id'] ?? 0);
            $result = marketplace_delete_admin_thread($DB, $id);
            if ($result['ok']) {
                if ($isAjax) {
                    $conversations = admin_msg_build_conversations($DB);
                    admin_msg_json([
                        'ok' => true,
                        'msg' => '会话已删除。',
                        'total_count' => count($conversations),
                        'unread_count' => admin_msg_unread_count($conversations),
                    ]);
                }
                header('Location: messages.php?deleted=1');
                exit;
            }
            $flash = $result['msg'];
            if ($isAjax) {
                admin_msg_json(['ok' => false, 'code' => $result['code'], 'msg' => $flash], 404);
            }
        } else {
            $flash = '无效操作。';
            if ($isAjax) {
                admin_msg_json(['ok' => false, 'msg' => $flash], 400);
            }
        }
    }
}

$conversations = admin_msg_build_conversations($DB);

if (isset($_GET['ajax']) && $_GET['ajax'] === 'thread') {
    $lookupId = intval($_GET['id'] ?? 0);
    $lookup = marketplace_admin_thread($DB, $lookupId);
    if (!$lookup['ok']) {
        admin_msg_json(['ok' => false, 'code' => $lookup['code'], 'msg' => $lookup['msg']], 404);
    }
    $rootId = intval($lookup['root']['id']);
    $userId = intval($lookup['uid']);
    $thread = $lookup['thread'];
    foreach ($thread as $msg) {
        if ($msg['recipient_role'] === 'admin' && !$msg['is_read']) {
            $DB->exec('UPDATE pre_user_message SET is_read=1 WHERE id=:id', [':id' => $msg['id']]);
        }
    }
    $conversations = admin_msg_build_conversations($DB);
    $conversation = admin_msg_find_conversation($conversations, $rootId);
    if (!$conversation) {
        $userData = $DB->getRow("SELECT username,nickname,faceimg FROM pre_user u WHERE uid=:uid LIMIT 1", [':uid' => $userId]) ?: [];
        $displayName = admin_msg_display_name($userData);
        $latestUser = $lookup['root'];
        foreach ($thread as $msg) {
            if ($msg['recipient_role'] === 'admin' && intval($msg['id']) > intval($latestUser['id'])) {
                $latestUser = $msg;
            }
        }
        $conversation = [
            'id' => $rootId,
            'latest_user' => $latestUser,
            'display_name' => $displayName,
            'username' => (string)($userData['username'] ?? ''),
            'avatar_url' => admin_msg_avatar_url($userData['faceimg'] ?? ''),
            'avatar_char' => admin_msg_avatar_char($displayName),
            'uid' => $userId,
        ];
    }
    admin_msg_json([
        'ok' => true,
        'conversation' => [
            'id' => $rootId,
            'reply_target_id' => intval($conversation['latest_user']['id']),
            'display_name' => $conversation['display_name'],
            'username' => $conversation['username'],
            'uid' => intval($conversation['uid']),
            'avatar_url' => $conversation['avatar_url'],
            'avatar_char' => $conversation['avatar_char'],
        ],
        'messages' => admin_msg_serialize_thread($thread, $conversation),
        'unread_count' => admin_msg_unread_count($conversations),
    ]);
}

if (isset($_GET['ajax']) && $_GET['ajax'] === 'list') {
    $conversations = admin_msg_build_conversations($DB);
    admin_msg_json([
        'ok' => true,
        'conversations' => admin_msg_list_payload($conversations),
        'total_count' => count($conversations),
        'unread_count' => admin_msg_unread_count($conversations),
    ]);
}

if (isset($_GET['sent'])) {
    $flash = '回复已发送。';
} elseif (isset($_GET['deleted'])) {
    $flash = '会话已删除。';
}

$initialOpenId = 0;
if (isset($_GET['id'])) {
    $requestedId = intval($_GET['id']);
    $matched = $requestedId > 0 ? admin_msg_find_conversation($conversations, $requestedId) : null;
    if ($matched) {
        $initialOpenId = intval($matched['id']);
    }
}

$totalCount = count($conversations);
$unreadCount = admin_msg_unread_count($conversations);
$initialListItems = admin_msg_list_payload($conversations);

include './head.php';
?>
<style>
.msg-page-wrap {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.msg-page-wrap [hidden] {
    display: none !important;
}

.msg-toolbar-card {
    margin-bottom: 0;
    padding: 16px 20px;
}

.msg-toolbar {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.msg-search {
    position: relative;
    flex: 1;
    min-width: 0;
    margin: 0;
}

.msg-search-icon {
    position: absolute;
    top: 50%;
    left: 16px;
    transform: translateY(-50%);
    color: var(--text-muted, #94a3b8);
    font-size: 14px;
    pointer-events: none;
}

.msg-search input {
    width: 100%;
    height: 42px;
    padding: 0 46px 0 40px;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: var(--border-radius, 10px);
    background: var(--bg-card, #ffffff);
    color: var(--text-primary, #1e293b);
    font-size: 14px;
    outline: none;
    -webkit-appearance: none;
    transition: border-color var(--transition-fast, 0.15s ease), box-shadow var(--transition-fast, 0.15s ease);
}

.msg-search input::placeholder {
    color: var(--text-muted, #94a3b8);
}

.msg-search input::-webkit-search-cancel-button {
    display: none;
}

.msg-search input:focus {
    border-color: var(--primary-color, #0d9488);
    box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.12);
}

.msg-search-clear {
    position: absolute;
    top: 50%;
    right: 0;
    transform: translateY(-50%);
    width: 42px;
    height: 42px;
    border: 0;
    border-radius: var(--border-radius, 10px);
    background: transparent;
    color: var(--text-muted, #94a3b8);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background var(--transition-fast, 0.15s ease), color var(--transition-fast, 0.15s ease);
}

.msg-search-clear[hidden] {
    display: none;
}

.msg-search-clear:hover {
    background: var(--bg-secondary, #f1f5f9);
    color: var(--text-primary, #1e293b);
}

.msg-filters {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.msg-filter-btn {
    width: auto;
    max-width: none;
    min-height: 38px;
    padding: 0 16px;
    border: 0;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: background var(--transition-fast, 0.15s ease), color var(--transition-fast, 0.15s ease);
}

.msg-filter-btn:hover {
    background: #e6ebf2;
    color: #334155;
}

.msg-filter-btn.is-active,
.msg-filter-btn.is-active:hover {
    background: var(--primary-color, #0d9488);
    color: #ffffff;
}

.msg-filter-btn:focus-visible {
    outline: 2px solid var(--primary-color, #0d9488);
    outline-offset: 2px;
}

.msg-filter-count {
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.06);
    color: inherit;
    font-size: 12px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.msg-filter-btn.is-active .msg-filter-count {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}

.msg-list {
    display: flex;
    flex-direction: column;
}

.msg-row,
.msg-row:link,
.msg-row:visited,
.msg-row:hover,
.msg-row:focus,
.msg-row:active {
    text-decoration: none;
    color: inherit;
}

.msg-row {
    position: relative;
    width: 100%;
    padding: 14px 16px;
    border: 0;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    background: transparent;
    text-align: left;
    display: flex;
    flex-direction: row;
    align-items: center;
    gap: 12px;
    cursor: pointer;
    transition: background var(--transition-fast, 0.15s ease);
}

.msg-row:last-child {
    border-bottom: 0;
}

.msg-row:hover {
    background: var(--gray-50, #f9fafb);
}

.msg-row:focus-visible {
    outline: 2px solid var(--primary-color, #0d9488);
    outline-offset: -2px;
}

.msg-row[hidden] {
    display: none;
}

.msg-row.is-unread {
    background: #f3fbfa;
}

.msg-row.is-unread:hover {
    background: #eaf7f4;
}

.msg-avatar {
    position: relative;
    width: 44px;
    height: 44px;
    flex: none;
    border-radius: 12px;
    background: #e6f6f4;
    color: var(--primary-dark, #0f766e);
    font-size: 16px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    overflow: visible;
}

.msg-avatar > span {
    position: relative;
    z-index: 0;
}

.msg-avatar img {
    position: absolute;
    inset: 0;
    z-index: 1;
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 12px;
    display: block;
}

.msg-unread-dot {
    position: absolute;
    top: -2px;
    right: -2px;
    z-index: 2;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--danger-color, #ef4444);
    box-shadow: 0 0 0 2px var(--bg-card, #ffffff);
}

.msg-row-body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.msg-row-name {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.4;
    color: var(--text-primary, #1e293b);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.msg-row-preview {
    font-size: 13px;
    line-height: 1.45;
    color: var(--text-secondary, #64748b);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.msg-row.is-unread .msg-row-name {
    font-weight: 700;
}

.msg-row.is-unread .msg-row-preview {
    color: var(--text-primary, #1e293b);
}

.msg-row-date {
    font-size: 12px;
    line-height: 1.3;
    color: var(--text-muted, #94a3b8);
}

.msg-empty-panel {
    padding: 48px 24px;
    border-radius: var(--border-radius-lg, 16px);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-align: center;
}

.msg-empty-panel .empty-state-icon {
    width: 56px;
    height: 56px;
    margin-bottom: 4px;
    border-radius: 16px;
    font-size: 22px;
}

.msg-empty-panel h3 {
    font-size: 15px;
    font-weight: 600;
}

.msg-empty-panel p {
    font-size: 13px;
}

.msg-empty-panel .btn {
    width: auto;
    max-width: none;
    margin-top: 8px;
    white-space: nowrap;
    flex-shrink: 0;
}

.msg-modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 1060;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 24px;
}

.msg-modal-overlay.is-open {
    display: flex;
    animation: msgOverlayIn 0.16s ease;
}

.msg-modal {
    width: 100%;
    max-width: 720px;
    height: min(82vh, 760px);
    background: var(--bg-card, #ffffff);
    border: 1px solid rgba(226, 232, 240, 0.9);
    border-radius: 16px;
    box-shadow: 0 24px 48px -16px rgba(15, 23, 42, 0.35);
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

.msg-modal-overlay.is-open .msg-modal {
    animation: msgModalIn 0.18s ease;
}

@keyframes msgOverlayIn {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}

@keyframes msgModalIn {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.99);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

.msg-modal-head {
    padding: 12px 16px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    background: var(--bg-card, #ffffff);
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-shrink: 0;
}

.msg-modal-user {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.msg-modal-avatar {
    position: relative;
    width: 40px;
    height: 40px;
    border-radius: 12px;
    flex: none;
    background: #e6f6f4;
    color: var(--primary-dark, #0f766e);
    font-size: 15px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.msg-modal-avatar img {
    position: absolute;
    inset: 0;
    z-index: 1;
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.msg-modal-user-meta {
    flex: 1;
    min-width: 0;
}

.msg-modal-user-meta h2 {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    line-height: 1.4;
    color: var(--text-primary, #1e293b);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.msg-modal-user-meta p {
    margin: 2px 0 0;
    font-size: 12px;
    line-height: 1.3;
    color: var(--text-muted, #94a3b8);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.msg-modal-user-meta p:empty {
    display: none;
}

.msg-modal-actions {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.msg-modal-actions form {
    margin: 0;
}

.msg-modal-delete {
    width: auto;
    max-width: none;
    min-height: 40px;
    padding: 0 12px;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: var(--border-radius, 10px);
    background: var(--bg-card, #ffffff);
    color: var(--danger-color, #ef4444);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: background var(--transition-fast, 0.15s ease), border-color var(--transition-fast, 0.15s ease), color var(--transition-fast, 0.15s ease);
}

.msg-modal-delete:hover {
    background: #fef2f2;
    border-color: #fecaca;
    color: #dc2626;
}

.msg-modal-delete:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.msg-modal-close {
    width: 40px;
    height: 40px;
    padding: 0;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: var(--border-radius, 10px);
    background: var(--bg-card, #ffffff);
    color: var(--text-secondary, #64748b);
    font-size: 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background var(--transition-fast, 0.15s ease), color var(--transition-fast, 0.15s ease);
}

.msg-modal-close:hover {
    background: var(--bg-primary, #f8fafc);
    color: var(--text-primary, #1e293b);
}

.msg-modal-thread {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 16px;
    background: var(--bg-primary, #f8fafc);
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.msg-thread-state {
    margin: auto;
    padding: 24px 16px;
    text-align: center;
    color: var(--text-secondary, #64748b);
    font-size: 13px;
}

.msg-thread-state > i {
    display: block;
    margin-bottom: 8px;
    font-size: 28px;
    color: var(--text-muted, #94a3b8);
}

.msg-thread-state h3 {
    margin: 0;
    font-size: 15px;
    line-height: 1.4;
}

.msg-thread-state p {
    margin: 8px 0 0;
    line-height: 1.6;
}

.msg-thread-state .btn {
    width: auto;
    max-width: none;
    margin-top: 16px;
    white-space: nowrap;
    flex-shrink: 0;
}

.msg-bubble-row {
    display: flex;
    flex-direction: row;
    align-items: flex-end;
    gap: 8px;
}

.msg-bubble-row.is-admin {
    flex-direction: row-reverse;
}

.msg-bubble-row.is-system {
    justify-content: center;
}

.msg-bubble-avatar {
    position: relative;
    width: 32px;
    height: 32px;
    flex: none;
    border-radius: 10px;
    overflow: hidden;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 700;
}

.msg-bubble-avatar.is-user {
    background: #e6f6f4;
    color: var(--primary-dark, #0f766e);
}

.msg-bubble-avatar.is-admin {
    background: linear-gradient(135deg, #0d9488 0%, #14b8a6 100%);
    color: #ffffff;
}

.msg-bubble-avatar img {
    position: absolute;
    inset: 0;
    z-index: 1;
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.msg-bubble {
    max-width: min(78%, 520px);
    padding: 8px 12px;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 14px 14px 14px 4px;
    background: var(--bg-card, #ffffff);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    overflow-wrap: anywhere;
}

.msg-bubble.is-admin {
    border-color: #bfe7e1;
    border-radius: 14px 14px 4px 14px;
    background: #e8f8f5;
}

.msg-bubble.is-system {
    max-width: 92%;
    border-color: transparent;
    border-radius: 12px;
    background: #e9eef5;
    box-shadow: none;
}

.msg-bubble-text {
    margin: 0;
    font-size: 14px;
    line-height: 1.7;
    color: var(--text-primary, #1e293b);
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.msg-bubble-time {
    display: block;
    margin-top: 4px;
    text-align: right;
    font-size: 11px;
    line-height: 1.4;
    color: #475569;
    white-space: nowrap;
}

.msg-modal-composer {
    padding: 12px 16px;
    padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px));
    border-top: 1px solid var(--border-color, #e2e8f0);
    background: var(--bg-card, #ffffff);
    flex-shrink: 0;
}

.msg-modal-feedback {
    margin-bottom: 8px;
    padding: 8px 12px;
    border-radius: var(--border-radius, 10px);
    font-size: 13px;
    line-height: 1.5;
}

.msg-modal-feedback[hidden] {
    display: none;
}

.msg-modal-feedback.is-error {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}

.msg-modal-feedback.is-success {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}

.msg-modal-composer textarea {
    display: block;
    width: 100%;
    min-height: 76px;
    max-height: 160px;
    padding: 8px 12px;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: var(--border-radius, 10px);
    background: var(--bg-primary, #f8fafc);
    color: var(--text-primary, #1e293b);
    font-family: inherit;
    font-size: 14px;
    line-height: 1.6;
    resize: vertical;
    outline: none;
    transition: border-color var(--transition-fast, 0.15s ease), box-shadow var(--transition-fast, 0.15s ease), background var(--transition-fast, 0.15s ease);
}

.msg-modal-composer textarea:focus {
    background: var(--bg-card, #ffffff);
    border-color: var(--primary-color, #0d9488);
    box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.12);
}

.msg-composer-bar {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 8px;
}

.msg-composer-hint {
    font-size: 12px;
    color: var(--text-muted, #94a3b8);
    white-space: nowrap;
    flex-shrink: 0;
}

.msg-composer-bar .btn {
    width: auto;
    max-width: none;
    white-space: nowrap;
    flex-shrink: 0;
}

@media (max-width: 767px) {
    .msg-toolbar-card {
        padding: 12px;
    }

    .msg-toolbar {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }

    .msg-filters {
        width: 100%;
    }

    .msg-filter-btn {
        flex: 1;
        min-width: 0;
    }

    .msg-row {
        padding: 12px 14px;
    }

    .msg-empty-panel {
        padding: 36px 16px;
    }

    .msg-modal-overlay {
        padding: 0;
    }

    .msg-modal {
        max-width: 100%;
        height: 100%;
        height: 100dvh;
        border: 0;
        border-radius: 0;
    }

    .msg-modal-head {
        padding: 12px;
    }

    .msg-modal-avatar {
        width: 36px;
        height: 36px;
        border-radius: 10px;
    }

    .msg-modal-delete {
        padding: 0 10px;
        gap: 4px;
    }

    .msg-modal-thread {
        padding: 12px;
        gap: 12px;
    }

    .msg-bubble {
        max-width: calc(100% - 44px);
    }

    .msg-bubble.is-system {
        max-width: 92%;
    }

    .msg-modal-composer {
        padding: 12px;
        padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px));
    }

    .msg-composer-bar .btn {
        padding: 0 16px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .msg-modal-overlay.is-open,
    .msg-modal-overlay.is-open .msg-modal {
        animation: none;
    }
}
</style>

<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-envelope"></i></div>
            <h1>用户消息</h1>
        </div>
    </div>

    <?php if ($flash): ?>
    <div class="alert alert-info" role="status"><i class="fa fa-info-circle"></i> <span><?php echo htmlspecialchars($flash, ENT_QUOTES, 'UTF-8'); ?></span></div>
    <?php endif; ?>

    <div class="msg-page-wrap">
        <div class="filter-section msg-toolbar-card" role="search" aria-label="搜索与筛选会话">
            <div class="msg-toolbar">
                <label class="msg-search">
                    <i class="fa fa-search msg-search-icon" aria-hidden="true"></i>
                    <input id="msg-search" type="search" placeholder="搜索用户或消息内容" autocomplete="off">
                    <button type="button" id="msg-search-clear" class="msg-search-clear" aria-label="清空搜索" hidden><i class="fa fa-times"></i></button>
                </label>
                <div class="msg-filters" role="group" aria-label="筛选会话">
                    <button type="button" class="msg-filter-btn is-active" data-filter="all" aria-pressed="true">全部 <span class="msg-filter-count" id="msg-count-all"><?php echo $totalCount; ?></span></button>
                    <button type="button" class="msg-filter-btn" data-filter="unread" aria-pressed="false">未读 <span class="msg-filter-count" id="msg-count-unread"><?php echo $unreadCount; ?></span></button>
                </div>
            </div>
        </div>

        <div class="table-section" id="msg-list-section"<?php echo $conversations ? '' : ' hidden'; ?>>
            <div class="msg-list" id="msg-list">
                <?php foreach ($conversations as $conversation):
                    $latest = $conversation['latest'];
                    $previewText = admin_msg_preview((string)$latest['content']);
                    $dateText = admin_msg_format_date((string)$latest['created_at']);
                    $fullTimeText = admin_msg_format_time((string)$latest['created_at']);
                    $searchHaystack = mb_strtolower(implode(' ', $conversation['search_parts']), 'UTF-8');
                ?>
                <a class="msg-row<?php echo $conversation['unread'] ? ' is-unread' : ''; ?>"
                   href="?id=<?php echo intval($conversation['id']); ?>"
                   data-id="<?php echo intval($conversation['id']); ?>"
                   data-unread="<?php echo $conversation['unread'] ? '1' : '0'; ?>"
                   data-search="<?php echo htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="msg-avatar" aria-hidden="true">
                        <img src="<?php echo htmlspecialchars(($conversation['list_avatar_url'] ?? '') !== '' ? $conversation['list_avatar_url'] : '../assets/img/avatar.png', ENT_QUOTES, 'UTF-8'); ?>" alt="" onerror="this.onerror=null;this.src='../assets/img/avatar.png';this.onerror=this.remove.bind(this)">
                        <span><?php echo htmlspecialchars($conversation['list_avatar_char'] ?? '管', ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php if ($conversation['unread']): ?><i class="msg-unread-dot" aria-label="未读"></i><?php endif; ?>
                    </span>
                    <span class="msg-row-body">
                        <span class="msg-row-name"><?php echo htmlspecialchars($conversation['display_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="msg-row-preview"><?php echo htmlspecialchars($previewText, ENT_QUOTES, 'UTF-8'); ?></span>
                        <time class="msg-row-date" title="<?php echo htmlspecialchars($fullTimeText, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8'); ?></time>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="empty-state msg-empty-panel table-section" id="msg-empty-panel"<?php echo $conversations ? ' hidden' : ''; ?>>
            <div class="empty-state-icon is-brand"><i class="fa fa-inbox"></i></div>
            <h3>暂时没有用户消息</h3>
            <p>用户发送咨询或反馈后，会话会显示在这里。</p>
        </div>
        <div class="empty-state msg-empty-panel table-section" id="msg-filter-empty" hidden>
            <div class="empty-state-icon"><i class="fa fa-search"></i></div>
            <h3>没有匹配的会话</h3>
            <p>请调整搜索词或切换筛选条件后再试。</p>
            <button type="button" class="btn btn-default" id="msg-reset-filters"><i class="fa fa-refresh"></i> 重置筛选</button>
        </div>
    </div>
</div>

<div class="msg-modal-overlay" id="msg-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="msg-modal-name" hidden>
    <div class="msg-modal" id="msg-modal">
        <div class="msg-modal-head">
            <div class="msg-modal-user">
                <span class="msg-modal-avatar" id="msg-modal-avatar" aria-hidden="true"></span>
                <div class="msg-modal-user-meta">
                    <h2 id="msg-modal-name">会话详情</h2>
                    <p id="msg-modal-sub"></p>
                </div>
            </div>
            <div class="msg-modal-actions">
                <form method="post" id="msg-delete-form">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="id" id="msg-delete-id" value="">
                    <button type="submit" class="msg-modal-delete" id="msg-delete-btn"><i class="fa fa-trash-o"></i> 删除</button>
                </form>
                <button type="button" class="msg-modal-close" id="msg-modal-close" aria-label="关闭对话"><i class="fa fa-times"></i></button>
            </div>
        </div>

        <div class="msg-modal-thread" id="msg-modal-thread" aria-live="polite"></div>

        <form method="post" class="msg-modal-composer" id="msg-reply-form">
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="id" id="msg-reply-id" value="">
            <div class="msg-modal-feedback" id="msg-modal-feedback" hidden></div>
            <textarea id="msg-reply-content" name="content" maxlength="2000" required placeholder="输入回复内容（Ctrl + Enter 快速发送）"></textarea>
            <div class="msg-composer-bar">
                <span class="msg-composer-hint" id="msg-char-count">0 / 2000</span>
                <button type="submit" class="btn btn-primary" id="msg-reply-submit"><i class="fa fa-paper-plane"></i> 发送回复</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var initialOpenId = <?php echo intval($initialOpenId); ?>;
    var initialList = <?php echo json_encode($initialListItems, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var searchInput = document.getElementById('msg-search');
    var clearSearchBtn = document.getElementById('msg-search-clear');
    var filterButtons = Array.prototype.slice.call(document.querySelectorAll('.msg-filter-btn'));
    var listSectionEl = document.getElementById('msg-list-section');
    var listEl = document.getElementById('msg-list');
    var emptyPanelEl = document.getElementById('msg-empty-panel');
    var filterEmptyEl = document.getElementById('msg-filter-empty');
    var resetFiltersBtn = document.getElementById('msg-reset-filters');
    var countAllEl = document.getElementById('msg-count-all');
    var countUnreadEl = document.getElementById('msg-count-unread');

    var overlayEl = document.getElementById('msg-modal-overlay');
    var closeBtn = document.getElementById('msg-modal-close');
    var modalAvatarEl = document.getElementById('msg-modal-avatar');
    var modalNameEl = document.getElementById('msg-modal-name');
    var modalSubEl = document.getElementById('msg-modal-sub');
    var threadEl = document.getElementById('msg-modal-thread');
    var feedbackEl = document.getElementById('msg-modal-feedback');
    var replyForm = document.getElementById('msg-reply-form');
    var replyIdInput = document.getElementById('msg-reply-id');
    var replyTextarea = document.getElementById('msg-reply-content');
    var replySubmitBtn = document.getElementById('msg-reply-submit');
    var charCountEl = document.getElementById('msg-char-count');
    var deleteForm = document.getElementById('msg-delete-form');
    var deleteIdInput = document.getElementById('msg-delete-id');
    var deleteBtn = document.getElementById('msg-delete-btn');

    var activeFilter = 'all';
    var currentConversationId = 0;
    var lastTriggerEl = null;
    var lastListJson = JSON.stringify(initialList || []);
    var lastThreadSignature = null;
    var lastThreadMaxId = 0;
    var conversationDeleted = false;
    var replyBusy = false;
    var threadPollTimer = null;
    var listPollTimer = null;
    var THREAD_POLL_MS = 4000;
    var LIST_POLL_MS = 5000;

    function getRows() {
        return listEl ? Array.prototype.slice.call(listEl.querySelectorAll('.msg-row')) : [];
    }

    function syncCounts() {
        var rows = getRows();
        var unread = 0;
        rows.forEach(function (row) {
            if (row.getAttribute('data-unread') === '1') {
                unread++;
            }
        });
        if (countAllEl) {
            countAllEl.textContent = String(rows.length);
        }
        if (countUnreadEl) {
            countUnreadEl.textContent = String(unread);
        }
    }

    function updateFilterView() {
        var rows = getRows();
        var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        if (clearSearchBtn) {
            clearSearchBtn.hidden = query === '';
        }
        if (rows.length === 0) {
            if (filterEmptyEl) {
                filterEmptyEl.hidden = true;
            }
            if (emptyPanelEl) {
                emptyPanelEl.hidden = false;
            }
            if (listSectionEl) {
                listSectionEl.hidden = true;
            }
            return;
        }
        if (emptyPanelEl) {
            emptyPanelEl.hidden = true;
        }
        var shown = 0;
        rows.forEach(function (row) {
            var haystack = (row.getAttribute('data-search') || '').toLowerCase();
            var matchesText = query === '' || haystack.indexOf(query) !== -1;
            var matchesFilter = activeFilter === 'all' || row.getAttribute('data-unread') === '1';
            var visible = matchesText && matchesFilter;
            row.hidden = !visible;
            if (visible) {
                shown++;
            }
        });
        if (listSectionEl) {
            listSectionEl.hidden = shown === 0;
        }
        if (filterEmptyEl) {
            filterEmptyEl.hidden = shown > 0;
        }
    }

    function createEl(tag, className, text) {
        var el = document.createElement(tag);
        if (className) {
            el.className = className;
        }
        if (typeof text === 'string') {
            el.textContent = text;
        }
        return el;
    }

    function setFeedback(type, text) {
        if (!feedbackEl) {
            return;
        }
        if (!text) {
            feedbackEl.hidden = true;
            feedbackEl.textContent = '';
            feedbackEl.className = 'msg-modal-feedback';
            return;
        }
        feedbackEl.className = 'msg-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        feedbackEl.textContent = text;
        feedbackEl.hidden = false;
    }

    function renderAvatar(container, avatarUrl, avatarChar) {
        while (container.firstChild) {
            container.removeChild(container.firstChild);
        }
        var img = document.createElement('img');
        img.alt = '';
        img.src = avatarUrl || '../assets/img/avatar.png';
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = '../assets/img/avatar.png';
                return;
            }
            img.remove();
        };
        container.appendChild(img);
        container.appendChild(createEl('span', '', avatarChar || '用'));
    }

    function buildRow(item) {
        var row = createEl('a', 'msg-row' + (item.unread ? ' is-unread' : ''));
        row.href = '?id=' + encodeURIComponent(item.id);
        row.setAttribute('data-id', String(item.id));
        row.setAttribute('data-unread', item.unread ? '1' : '0');
        row.setAttribute('data-search', item.search || '');
        var avatar = createEl('span', 'msg-avatar');
        avatar.setAttribute('aria-hidden', 'true');
        var img = document.createElement('img');
        img.alt = '';
        img.src = item.avatar_url || '../assets/img/avatar.png';
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = '../assets/img/avatar.png';
                return;
            }
            img.remove();
        };
        avatar.appendChild(img);
        avatar.appendChild(createEl('span', '', item.avatar_char || '用'));
        if (item.unread) {
            var dot = createEl('i', 'msg-unread-dot');
            dot.setAttribute('aria-label', '未读');
            avatar.appendChild(dot);
        }
        row.appendChild(avatar);
        var body = createEl('span', 'msg-row-body');
        body.appendChild(createEl('span', 'msg-row-name', item.display_name || '用户'));
        body.appendChild(createEl('span', 'msg-row-preview', item.preview || '（空消息）'));
        var timeEl = createEl('time', 'msg-row-date', item.date || item.full_time || '');
        timeEl.title = item.full_time || item.date || '';
        body.appendChild(timeEl);
        row.appendChild(body);
        return row;
    }

    function renderList(items) {
        if (!listEl) {
            return;
        }
        while (listEl.firstChild) {
            listEl.removeChild(listEl.firstChild);
        }
        (items || []).forEach(function (item) {
            listEl.appendChild(buildRow(item));
        });
        syncCounts();
        updateFilterView();
    }

    function removeRow(convId) {
        if (!listEl) {
            return;
        }
        var row = listEl.querySelector('.msg-row[data-id="' + convId + '"]');
        if (row) {
            row.remove();
        }
    }

    function refreshList() {
        return fetch('messages.php?ajax=list', {
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok || !Array.isArray(data.conversations)) {
                    return data;
                }
                var json = JSON.stringify(data.conversations);
                if (json !== lastListJson) {
                    lastListJson = json;
                    renderList(data.conversations);
                } else {
                    if (countAllEl && typeof data.total_count === 'number') {
                        countAllEl.textContent = String(data.total_count);
                    }
                    if (countUnreadEl && typeof data.unread_count === 'number') {
                        countUnreadEl.textContent = String(data.unread_count);
                    }
                }
                if (currentConversationId && !conversationDeleted && overlayEl && !overlayEl.hidden) {
                    var exists = data.conversations.some(function (item) {
                        return parseInt(item.id, 10) === currentConversationId;
                    });
                    if (!exists) {
                        showConversationDeleted(currentConversationId);
                    }
                }
                return data;
            });
    }

    function scheduleListPoll() {
        if (listPollTimer) {
            clearTimeout(listPollTimer);
        }
        listPollTimer = setTimeout(function () {
            if (document.hidden) {
                scheduleListPoll();
                return;
            }
            refreshList()
                .then(function () {
                    scheduleListPoll();
                })
                .catch(function () {
                    scheduleListPoll();
                });
        }, LIST_POLL_MS);
    }

    function renderThreadLoading() {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        var box = createEl('div', 'msg-thread-state');
        var icon = createEl('i', 'fa fa-spinner fa-spin fa-2x');
        var text = createEl('p', '', '正在加载对话记录...');
        text.style.marginTop = '12px';
        box.appendChild(icon);
        box.appendChild(text);
        threadEl.appendChild(box);
    }

    function renderThreadError(message, convId) {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        var box = createEl('div', 'msg-thread-state');
        var iconWrap = createEl('div', 'empty-state-icon is-danger');
        iconWrap.style.margin = '0 auto 12px';
        iconWrap.appendChild(createEl('i', 'fa fa-exclamation-circle'));
        var title = createEl('h3', '', '加载会话失败');
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        var desc = createEl('p', '', message || '请检查网络后重试');
        desc.style.margin = '0';
        var retryBtn = createEl('button', 'btn btn-default', '重新加载');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', function () {
            openConversation(convId, lastTriggerEl);
        });
        box.appendChild(iconWrap);
        box.appendChild(title);
        box.appendChild(desc);
        box.appendChild(retryBtn);
        threadEl.appendChild(box);
    }

    function renderConversationDeleted() {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        var box = createEl('div', 'msg-thread-state');
        var iconWrap = createEl('div', 'empty-state-icon is-danger');
        iconWrap.style.margin = '0 auto 12px';
        iconWrap.appendChild(createEl('i', 'fa fa-trash-o'));
        var title = createEl('h3', '', '该对话已删除');
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        var desc = createEl('p', '', '用户已删除该对话，无法继续回复。请关闭窗口，等待用户重新发起对话。');
        desc.style.margin = '0';
        var closeBtn2 = createEl('button', 'btn btn-default', '关闭窗口');
        closeBtn2.type = 'button';
        closeBtn2.addEventListener('click', closeModal);
        box.appendChild(iconWrap);
        box.appendChild(title);
        box.appendChild(desc);
        box.appendChild(closeBtn2);
        threadEl.appendChild(box);
    }

    function showConversationDeleted(convId) {
        if (!convId) {
            return;
        }
        if (currentConversationId && convId !== currentConversationId) {
            removeRow(convId);
            syncCounts();
            updateFilterView();
            return;
        }
        conversationDeleted = true;
        stopThreadPoll();
        lastThreadSignature = null;
        lastThreadMaxId = 0;
        setFeedback('', '');
        renderConversationDeleted();
        if (replyForm) {
            replyForm.style.display = 'none';
        }
        if (deleteForm) {
            deleteForm.style.display = 'none';
        }
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        removeRow(convId);
        syncCounts();
        updateFilterView();
    }

    function renderMessages(messages) {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        if (!messages || messages.length === 0) {
            var emptyBox = createEl('div', 'msg-thread-state');
            var emptyIcon = createEl('i', 'fa fa-comments-o');
            emptyIcon.setAttribute('aria-hidden', 'true');
            emptyBox.appendChild(emptyIcon);
            emptyBox.appendChild(createEl('p', '', '暂无对话记录'));
            threadEl.appendChild(emptyBox);
            return;
        }
        messages.forEach(function (item) {
            var role = item.role === 'admin' ? 'admin' : (item.role === 'system' ? 'system' : 'user');
            var row = createEl('div', 'msg-bubble-row is-' + role);
            if (role !== 'system') {
                var avatar = createEl('span', 'msg-bubble-avatar is-' + role);
                avatar.setAttribute('aria-hidden', 'true');
                if (role === 'user') {
                    renderAvatar(avatar, item.avatar_url, item.avatar_char || '用');
                } else {
                    renderAvatar(avatar, item.avatar_url, item.avatar_char || '管');
                }
                row.appendChild(avatar);
            }
            var bubble = createEl('article', 'msg-bubble is-' + role);
            bubble.appendChild(createEl('div', 'msg-bubble-text', item.content));
            var timeEl = createEl('time', 'msg-bubble-time', item.date || item.time || '');
            if (item.time) {
                timeEl.title = item.time;
            }
            bubble.appendChild(timeEl);
            row.appendChild(bubble);
            threadEl.appendChild(row);
        });
        threadEl.scrollTop = threadEl.scrollHeight;
    }

    function messagesSignature(messages) {
        return (messages || []).map(function (item) {
            return item.id + ':' + item.role + ':' + item.content;
        }).join('\n');
    }

    function maxMessageId(messages) {
        var max = 0;
        (messages || []).forEach(function (item) {
            var id = parseInt(item.id, 10) || 0;
            if (id > max) {
                max = id;
            }
        });
        return max;
    }

    function applyMessages(messages) {
        var sig = messagesSignature(messages);
        if (sig === lastThreadSignature) {
            return;
        }
        renderMessages(messages);
        lastThreadSignature = sig;
        lastThreadMaxId = maxMessageId(messages);
    }

    function stopThreadPoll() {
        if (threadPollTimer) {
            clearTimeout(threadPollTimer);
            threadPollTimer = null;
        }
    }

    function scheduleThreadPoll(convId) {
        stopThreadPoll();
        threadPollTimer = setTimeout(function () {
            if (currentConversationId !== convId || !overlayEl || overlayEl.hidden || conversationDeleted) {
                return;
            }
            if (document.hidden || replyBusy) {
                scheduleThreadPoll(convId);
                return;
            }
            fetch('messages.php?ajax=thread&id=' + encodeURIComponent(convId), {
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json();
                })
                .then(function (data) {
                    if (currentConversationId !== convId || !overlayEl || overlayEl.hidden || conversationDeleted) {
                        return;
                    }
                    if (data && data.ok) {
                        var messages = data.messages || [];
                        if (maxMessageId(messages) >= lastThreadMaxId) {
                            applyMessages(messages);
                        }
                        if (data.conversation) {
                            if (modalNameEl) {
                                modalNameEl.textContent = '对话详情';
                            }
                            if (modalSubEl) {
                                modalSubEl.textContent = '';
                            }
                            renderAvatar(modalAvatarEl, data.conversation.avatar_url, data.conversation.avatar_char);
                            if (data.conversation.reply_target_id) {
                                replyIdInput.value = String(data.conversation.reply_target_id);
                            }
                        }
                        if (typeof data.unread_count === 'number' && countUnreadEl) {
                            countUnreadEl.textContent = String(data.unread_count);
                        }
                        markRowRead(convId);
                        scheduleThreadPoll(convId);
                    } else if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                    } else {
                        scheduleThreadPoll(convId);
                    }
                })
                .catch(function () {
                    if (currentConversationId === convId && !conversationDeleted) {
                        scheduleThreadPoll(convId);
                    }
                });
        }, THREAD_POLL_MS);
    }

    function markRowRead(convId) {
        var row = listEl ? listEl.querySelector('.msg-row[data-id="' + convId + '"]') : null;
        if (!row) {
            return;
        }
        row.setAttribute('data-unread', '0');
        row.classList.remove('is-unread');
        var dot = row.querySelector('.msg-unread-dot');
        if (dot) {
            dot.remove();
        }
    }

    function openModalShell() {
        overlayEl.hidden = false;
        overlayEl.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        stopThreadPoll();
        overlayEl.classList.remove('is-open');
        overlayEl.hidden = true;
        document.body.style.overflow = '';
        currentConversationId = 0;
        conversationDeleted = false;
        setFeedback('', '');
        if (window.history && window.history.replaceState && window.location.search.indexOf('id=') !== -1) {
            window.history.replaceState({}, '', 'messages.php');
        }
        if (lastTriggerEl && typeof lastTriggerEl.focus === 'function') {
            lastTriggerEl.focus();
        }
    }

    function openConversation(convId, triggerEl) {
        stopThreadPoll();
        lastTriggerEl = triggerEl || null;
        currentConversationId = convId;
        conversationDeleted = false;
        lastThreadSignature = null;
        lastThreadMaxId = 0;
        setFeedback('', '');
        replyTextarea.value = '';
        charCountEl.textContent = '0 / 2000';
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        replyTextarea.disabled = false;
        if (replyForm) {
            replyForm.style.display = '';
        }
        if (deleteForm) {
            deleteForm.style.display = '';
        }

        var triggerAvatarUrl = '';
        var triggerAvatarChar = '用';
        if (triggerEl) {
            var rowImg = triggerEl.querySelector('.msg-avatar img');
            var rowChar = triggerEl.querySelector('.msg-avatar > span');
            triggerAvatarUrl = rowImg ? rowImg.getAttribute('src') || '' : '';
            triggerAvatarChar = rowChar ? rowChar.textContent : '用';
        }
        modalNameEl.textContent = '对话详情';
        modalSubEl.textContent = '';
        renderAvatar(modalAvatarEl, triggerAvatarUrl, triggerAvatarChar);
        openModalShell();
        renderThreadLoading();

        fetch('messages.php?ajax=thread&id=' + encodeURIComponent(convId), {
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (currentConversationId !== convId) {
                    return;
                }
                if (!data || !data.ok) {
                    if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                        return;
                    }
                    renderThreadError(data && data.msg ? data.msg : '会话加载失败', convId);
                    return;
                }
                var conv = data.conversation;
                modalNameEl.textContent = '对话详情';
                modalSubEl.textContent = '';
                renderAvatar(modalAvatarEl, conv.avatar_url, conv.avatar_char);
                replyIdInput.value = String(conv.reply_target_id || conv.id);
                deleteIdInput.value = String(conv.id);
                replySubmitBtn.disabled = false;
                deleteBtn.disabled = false;
                applyMessages(data.messages);
                markRowRead(conv.id);
                if (countUnreadEl && typeof data.unread_count === 'number') {
                    countUnreadEl.textContent = String(data.unread_count);
                }
                updateFilterView();
                scheduleThreadPoll(convId);
            })
            .catch(function () {
                if (currentConversationId === convId) {
                    renderThreadError('网络异常，未能读取会话内容', convId);
                }
            });
    }

    if (searchInput) {
        searchInput.addEventListener('input', updateFilterView);
    }

    if (clearSearchBtn) {
        clearSearchBtn.addEventListener('click', function () {
            searchInput.value = '';
            updateFilterView();
            searchInput.focus();
        });
    }

    filterButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeFilter = btn.getAttribute('data-filter') || 'all';
            filterButtons.forEach(function (item) {
                var selected = item === btn;
                item.classList.toggle('is-active', selected);
                item.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });
            updateFilterView();
        });
    });

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
            }
            activeFilter = 'all';
            filterButtons.forEach(function (item) {
                var selected = item.getAttribute('data-filter') === 'all';
                item.classList.toggle('is-active', selected);
                item.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });
            updateFilterView();
        });
    }

    if (listEl) {
        listEl.addEventListener('click', function (e) {
            var row = e.target.closest('.msg-row');
            if (!row) {
                return;
            }
            e.preventDefault();
            var id = parseInt(row.getAttribute('data-id') || '0', 10);
            if (id > 0) {
                openConversation(id, row);
            }
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', closeModal);
    }

    if (overlayEl) {
        overlayEl.addEventListener('click', function (e) {
            if (e.target === overlayEl) {
                closeModal();
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && overlayEl && !overlayEl.hidden) {
            closeModal();
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshList().catch(function () {});
        }
    });

    if (replyTextarea) {
        replyTextarea.addEventListener('input', function () {
            charCountEl.textContent = replyTextarea.value.length + ' / 2000';
        });
        replyTextarea.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                if (!replySubmitBtn.disabled) {
                    replyForm.requestSubmit ? replyForm.requestSubmit() : replyForm.dispatchEvent(new Event('submit', { cancelable: true }));
                }
            }
        });
    }

    if (replyForm) {
        replyForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (conversationDeleted) {
                return;
            }
            var text = replyTextarea.value.trim();
            if (!text) {
                setFeedback('error', '回复内容不能为空。');
                replyTextarea.focus();
                return;
            }
            setFeedback('', '');
            replyBusy = true;
            replySubmitBtn.disabled = true;
            var formData = new FormData(replyForm);
            formData.append('ajax', '1');

            fetch('messages.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json();
                })
                .then(function (data) {
                    replyBusy = false;
                    replySubmitBtn.disabled = false;
                    if (!data || !data.ok) {
                        if (data && data.code === 'deleted' && currentConversationId) {
                            showConversationDeleted(currentConversationId);
                            return;
                        }
                        setFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                        return;
                    }
                    replyTextarea.value = '';
                    charCountEl.textContent = '0 / 2000';
                    setFeedback('success', data.msg || '回复已发送。');
                    if (data.reply_target_id) {
                        replyIdInput.value = String(data.reply_target_id);
                    }
                    applyMessages(data.messages);
                    markRowRead(data.conversation_id);
                    if (typeof data.unread_count === 'number' && countUnreadEl) {
                        countUnreadEl.textContent = String(data.unread_count);
                    }
                    refreshList().catch(function () {});
                    updateFilterView();
                })
                .catch(function () {
                    replyBusy = false;
                    replySubmitBtn.disabled = false;
                    setFeedback('error', '网络异常，发送失败。');
                });
        });
    }

    if (deleteForm) {
        deleteForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!window.confirm('确定删除这个会话？删除后将从消息列表移除。')) {
                return;
            }
            deleteBtn.disabled = true;
            var convId = parseInt(deleteIdInput.value || '0', 10);
            var formData = new FormData(deleteForm);
            formData.append('ajax', '1');

            fetch('messages.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json();
                })
                .then(function (data) {
                    deleteBtn.disabled = false;
                    if (!data || !data.ok) {
                        if (data && data.code === 'deleted' && currentConversationId) {
                            showConversationDeleted(currentConversationId);
                            return;
                        }
                        setFeedback('error', data && data.msg ? data.msg : '删除失败，请稍后重试。');
                        return;
                    }
                    removeRow(convId);
                    lastTriggerEl = null;
                    closeModal();
                    syncCounts();
                    updateFilterView();
                    refreshList().catch(function () {});
                })
                .catch(function () {
                    deleteBtn.disabled = false;
                    setFeedback('error', '网络异常，删除失败。');
                });
        });
    }

    if (initialOpenId > 0 && listEl) {
        var initialRow = listEl.querySelector('.msg-row[data-id="' + initialOpenId + '"]');
        if (initialRow) {
            openConversation(initialOpenId, initialRow);
        }
    }

    scheduleListPoll();
})();
</script>
</body>
</html>
