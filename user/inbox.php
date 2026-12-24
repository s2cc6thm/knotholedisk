<?php
chdir(dirname(__DIR__));
include 'includes/common.php';
if (!$islogin2) { header('Location: login.php'); exit; }
$uid = intval($uid);

$title = '消息 - ' . $conf['title'];
$flash = '';
$csrf = csrf_token();

function inbox_json(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

function inbox_format_date(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts !== false ? date('Y-m-d', $ts) : mb_substr(trim($datetime), 0, 10, 'UTF-8');
}

function inbox_format_time(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts !== false ? date('Y-m-d H:i', $ts) : trim($datetime);
}

function inbox_preview(string $content): string
{
    $normalized = preg_replace('/\s+/u', ' ', trim($content));
    return $normalized !== null && $normalized !== '' ? $normalized : '（空消息）';
}

function inbox_serialize_thread(array $thread, array $adminAvatar, string $userAvatarUrl, string $userChar): array
{
    $items = [];
    foreach ($thread as $message) {
        $role = (string)($message['sender_role'] ?? 'user');
        if ($role !== 'admin' && $role !== 'system') {
            $role = 'user';
        }
        $avatarUrl = '';
        $avatarChar = '系';
        if ($role === 'admin') {
            $avatarUrl = (string)$adminAvatar['url'];
            $avatarChar = (string)$adminAvatar['char'];
        } elseif ($role === 'user') {
            $avatarUrl = $userAvatarUrl;
            $avatarChar = $userChar;
        }
        $items[] = [
            'id' => intval($message['id']),
            'role' => $role,
            'content' => (string)($message['content'] ?? ''),
            'date' => inbox_format_date((string)($message['created_at'] ?? '')),
            'time' => inbox_format_time((string)($message['created_at'] ?? '')),
            'avatar_url' => $avatarUrl,
            'avatar_char' => $avatarChar,
        ];
    }
    return $items;
}

$adminAvatar = marketplace_admin_avatar_info();
$userFace = trim((string)($userrow['faceimg'] ?? ''));
$userAvatarUrl = '../assets/img/avatar.png';
if ($userFace !== '') {
    if (preg_match('#^(https?://|//|/)#i', $userFace)) {
        $userAvatarUrl = $userFace;
    } elseif (preg_match('#^(assets|uploads?|content|file)/#i', $userFace)) {
        $userAvatarUrl = '../' . $userFace;
    }
}
$userDisplayName = trim((string)($userrow['nickname'] ?? ''));
if ($userDisplayName === '') {
    $userDisplayName = trim((string)($userrow['username'] ?? ''));
}
if ($userDisplayName === '') {
    $userDisplayName = '我';
}
$userChar = mb_strtoupper(mb_substr($userDisplayName, 0, 1, 'UTF-8'), 'UTF-8');

$isAjaxPost = isset($_POST['ajax']) && $_POST['ajax'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = '';
    if (!checkRefererHost()) {
        $error = '请求来源无效，请刷新页面后重试。';
    } elseif (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = '请求已失效，请刷新页面后重试。';
    }
    if ($error !== '') {
        if ($isAjaxPost) {
            inbox_json(['ok' => false, 'msg' => $error], 403);
        }
        $flash = $error;
    } else {
        $action = $_POST['action'] ?? '';
        $errorCode = '';
        if ($action === 'compose') {
            $subject = trim((string)($_POST['subject'] ?? ''));
            $text = trim((string)($_POST['content'] ?? ''));
            if ($subject === '' || $text === '') {
                $error = '请填写消息主题和内容。';
            } elseif (mb_strlen($subject, 'UTF-8') > 100) {
                $error = '消息主题不能超过 100 个字符。';
            } elseif (mb_strlen($text, 'UTF-8') > 2000) {
                $error = '消息内容不能超过 2000 个字符。';
            } else {
                $rate = marketplace_check_user_message_rate($uid, human_verify_read_payload($_POST));
                if (!$rate['allowed']) {
                    $error = $rate['msg'];
                    $errorCode = $rate['code'];
                } else {
                    $cleanSubject = mb_substr(marketplace_clean_message_title($subject), 0, 100, 'UTF-8');
                    $newId = marketplace_add_message_id(0, 'admin', $cleanSubject, $text, 'user', $uid, null);
                    if ($newId <= 0) {
                        $error = '发送失败，请稍后重试。';
                    } elseif ($isAjaxPost) {
                        inbox_json(['ok' => true, 'msg' => '消息已发送。', 'conversation_id' => $newId]);
                    } else {
                        header('Location: inbox.php?id=' . $newId);
                        exit;
                    }
                }
            }
        } elseif ($action === 'reply') {
            $id = intval($_POST['id'] ?? 0);
            $text = trim((string)($_POST['content'] ?? ''));
            $lookup = marketplace_get_thread_for_user($DB, $id, $uid);
            if (!$lookup['ok']) {
                $error = $lookup['msg'];
                $status = 404;
                $errorCode = $lookup['code'];
            } elseif ($text === '') {
                $error = '消息内容不能为空。';
                $status = 400;
            } elseif (mb_strlen($text, 'UTF-8') > 2000) {
                $error = '消息内容不能超过 2000 个字符。';
                $status = 400;
            } else {
                $rate = marketplace_check_user_message_rate($uid, human_verify_read_payload($_POST));
                if (!$rate['allowed']) {
                    $error = $rate['msg'];
                    $errorCode = $rate['code'];
                    $status = 400;
                } else {
                    $root = $lookup['root'];
                    $rootId = intval($root['id']);
                    $thread = $lookup['thread'];
                    $threadTitle = mb_substr(marketplace_clean_message_title($root['title'] ?? ''), 0, 180, 'UTF-8');
                    if ($threadTitle === '') {
                        $threadTitle = '消息';
                    }
                    $newId = marketplace_add_message_id(0, 'admin', $threadTitle, $text, 'user', $uid, $rootId);
                    if ($newId <= 0) {
                        $error = '发送失败，请稍后重试。';
                        $status = 500;
                    } else {
                        foreach ($thread as $message) {
                            if ($message['recipient_role'] === 'user' && intval($message['recipient_uid']) === $uid && !$message['is_read']) {
                                $DB->exec('UPDATE pre_user_message SET is_read=1 WHERE id=:id', [':id' => $message['id']]);
                            }
                        }
                        $updatedLookup = marketplace_get_thread_for_user($DB, $rootId, $uid);
                        $thread = $updatedLookup['ok'] ? $updatedLookup['thread'] : [];
                        if ($isAjaxPost) {
                            inbox_json([
                                'ok' => true,
                                'msg' => '消息已发送。',
                                'conversation_id' => $rootId,
                                'messages' => inbox_serialize_thread($thread, $adminAvatar, $userAvatarUrl, $userChar),
                                'preview' => inbox_preview($text),
                                'date' => date('Y-m-d'),
                                'full_time' => date('Y-m-d H:i'),
                                'unread_count' => marketplace_unread_messages($uid),
                            ]);
                        }
                        header('Location: inbox.php?id=' . $rootId);
                        exit;
                    }
                }
            }
        } elseif ($action === 'delete') {
            $id = intval($_POST['id'] ?? 0);
            $result = marketplace_delete_thread_for_user($DB, $id, $uid);
            if (!$result['ok']) {
                $error = $result['msg'];
                $status = 404;
                $errorCode = $result['code'];
            } elseif ($isAjaxPost) {
                inbox_json([
                    'ok' => true,
                    'msg' => '会话已删除。',
                    'conversation_id' => $result['root_id'],
                    'unread_count' => marketplace_unread_messages($uid),
                ]);
            } else {
                header('Location: inbox.php?deleted=1');
                exit;
            }
        } else {
            $error = '无效操作。';
            $status = 400;
        }
        if ($error !== '') {
            if ($isAjaxPost) {
                $payload = ['ok' => false, 'msg' => $error];
                if ($errorCode !== '') {
                    $payload['code'] = $errorCode;
                }
                inbox_json($payload, $status ?? 400);
            }
            $flash = $error;
        }
    }
}

if (isset($_GET['ajax']) && $_GET['ajax'] === 'thread') {
    $lookupId = intval($_GET['id'] ?? 0);
    $lookup = marketplace_get_thread_for_user($DB, $lookupId, $uid);
    if (!$lookup['ok']) {
        inbox_json(['ok' => false, 'code' => $lookup['code'], 'msg' => $lookup['msg']], 404);
    }
    $thread = $lookup['thread'];
    $root = $lookup['root'];
    $rootId = intval($root['id']);
    foreach ($thread as $message) {
        if ($message['recipient_role'] === 'user' && intval($message['recipient_uid']) === $uid && !$message['is_read']) {
            $DB->exec('UPDATE pre_user_message SET is_read=1 WHERE id=:id', [':id' => $message['id']]);
        }
    }
    $hasAdmin = false;
    foreach ($thread as $message) {
        if ($message['sender_role'] === 'admin') {
            $hasAdmin = true;
            break;
        }
    }
    $subtitle = $hasAdmin || $root['sender_role'] !== 'system' ? '管理员' : '系统通知';
    inbox_json([
        'ok' => true,
        'conversation' => [
            'id' => $rootId,
            'title' => marketplace_clean_message_title($root['title'] ?? ''),
            'subtitle' => $subtitle,
            'avatar_url' => (string)$adminAvatar['url'],
            'avatar_char' => (string)$adminAvatar['char'],
        ],
        'messages' => inbox_serialize_thread($thread, $adminAvatar, $userAvatarUrl, $userChar),
        'unread_count' => marketplace_unread_messages($uid),
    ]);
}

if (isset($_GET['ajax']) && $_GET['ajax'] === 'list') {
    $conversations = marketplace_user_conversations($DB, $uid);
    inbox_json([
        'ok' => true,
        'conversations' => $conversations,
        'total_count' => count($conversations),
        'unread_count' => marketplace_unread_messages($uid),
    ]);
}

if (isset($_GET['deleted'])) {
    $flash = '会话已删除。';
}

$conversations = marketplace_user_conversations($DB, $uid);

$initialOpenId = 0;
if (isset($_GET['id'])) {
    $requestedId = intval($_GET['id']);
    foreach ($conversations as $conversation) {
        if (intval($conversation['id']) === $requestedId) {
            $initialOpenId = $requestedId;
            break;
        }
    }
}

$unreadCount = marketplace_unread_messages($uid);
$conversationCount = count($conversations);
$defaultAvatar = '../assets/img/avatar.png';
include SYSTEM_ROOT . 'header.php';
?>
<style>
.inbox-compose {
    margin-bottom: 18px;
    border: 1px solid var(--cb-border);
    border-radius: 14px;
    background: var(--cb-surface);
    box-shadow: var(--cb-shadow);
    overflow: hidden;
}

.inbox-compose summary {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 16px;
    list-style: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 700;
    color: var(--cb-heading);
    transition: background-color 0.15s;
}

.inbox-compose summary::-webkit-details-marker {
    display: none;
}

.inbox-compose summary:hover {
    background: var(--cb-light-bg);
}

.inbox-compose summary::after {
    content: "\f107";
    margin-left: auto;
    font-family: FontAwesome;
    font-size: 14px;
    color: var(--cb-muted);
    transition: transform 0.2s ease;
}

.inbox-compose[open] summary::after {
    transform: rotate(180deg);
}

.inbox-compose-form {
    display: grid;
    gap: 12px;
    padding: 16px 16px 18px;
    border-top: 1px solid var(--cb-border);
}

.inbox-compose-form input,
.inbox-compose-form textarea {
    width: 100%;
    padding: 11px 13px;
    border: 1px solid var(--cb-border-strong);
    border-radius: 10px;
    background: var(--cb-surface);
    color: var(--cb-heading);
    font-family: inherit;
    font-size: 13.5px;
    line-height: 1.6;
    outline: none;
    transition: border-color 0.15s, box-shadow 0.15s;
}

.inbox-compose-form input::placeholder,
.inbox-compose-form textarea::placeholder {
    color: var(--cb-subtle);
}

.inbox-compose-form input:focus,
.inbox-compose-form textarea:focus {
    border-color: var(--cb-primary);
    box-shadow: 0 0 0 3px var(--cb-primary-tint);
}

.inbox-compose-form textarea {
    min-height: 100px;
    resize: vertical;
}

.inbox-card {
    border: 1px solid var(--cb-border);
    border-radius: 14px;
    background: var(--cb-surface);
    box-shadow: var(--cb-shadow);
    overflow: hidden;
}

.inbox-card-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 16px;
    background: var(--cb-light-bg);
    border-bottom: 1px solid var(--cb-border);
}

.inbox-card-head h2 {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    color: var(--cb-heading);
}

.inbox-card-head .ol-chip {
    margin-left: auto;
}

.inbox-rows {
    display: flex;
    flex-direction: column;
}

.inbox-rows[hidden],
.inbox-card .ol-empty[hidden] {
    display: none !important;
}

.inbox-item,
.inbox-item:visited,
.inbox-item:hover,
.inbox-item:focus,
.inbox-item:active {
    color: inherit;
    text-decoration: none;
}

.inbox-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 16px;
    border-bottom: 1px solid var(--cb-border);
    transition: background-color 0.15s;
}

.inbox-item:last-child {
    border-bottom: 0;
}

.inbox-item:hover {
    background: var(--cb-light-bg);
}

.inbox-item.is-unread {
    background: var(--cb-primary-tint);
}

.inbox-avatar {
    position: relative;
    width: 46px;
    height: 46px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 16px;
    font-weight: 700;
    overflow: visible;
}

.inbox-avatar > span {
    position: relative;
    z-index: 0;
}

.inbox-avatar img {
    position: absolute;
    inset: 0;
    z-index: 1;
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 12px;
    display: block;
}

.inbox-unread-dot {
    position: absolute;
    top: -2px;
    right: -2px;
    z-index: 2;
    width: 11px;
    height: 11px;
    border-radius: 50%;
    background: var(--cb-danger);
    box-shadow: 0 0 0 2px var(--cb-surface);
}

.inbox-item-body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.inbox-item-top {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.inbox-item-title {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 14px;
    font-weight: 600;
    color: var(--cb-heading);
}

.inbox-item.is-unread .inbox-item-title {
    font-weight: 700;
}

.inbox-item-time {
    flex: none;
    font-size: 11.5px;
    color: var(--cb-subtle);
    font-variant-numeric: tabular-nums;
}

.inbox-item-preview {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 13px;
    line-height: 1.5;
    color: var(--cb-muted);
}

.inbox-item.is-unread .inbox-item-preview {
    color: var(--cb-text);
}

.inbox-modal-overlay[hidden] {
    display: none !important;
}

.inbox-modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 1060;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
}

.inbox-modal-overlay.is-open {
    display: flex;
    animation: inboxOverlayIn 0.16s ease;
}

.inbox-modal {
    width: 100%;
    max-width: 720px;
    height: min(82vh, 760px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid var(--cb-border);
    border-radius: 16px;
    background: var(--cb-surface);
    box-shadow: var(--cb-shadow-md);
}

.inbox-modal-overlay.is-open .inbox-modal {
    animation: inboxModalIn 0.18s ease;
}

@keyframes inboxOverlayIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes inboxModalIn {
    from { opacity: 0; transform: translateY(8px) scale(0.99); }
    to { opacity: 1; transform: none; }
}

.inbox-modal-head {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-shrink: 0;
    padding: 12px 16px;
    border-bottom: 1px solid var(--cb-border);
    background: var(--cb-surface);
}

.inbox-modal-avatar {
    position: relative;
    width: 40px;
    height: 40px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 15px;
    font-weight: 700;
    overflow: hidden;
}

.inbox-modal-avatar img {
    position: absolute;
    inset: 0;
    z-index: 1;
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.inbox-modal-meta {
    flex: 1;
    min-width: 0;
}

.inbox-modal-meta h2 {
    margin: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 15px;
    font-weight: 600;
    line-height: 1.4;
    color: var(--cb-heading);
}

.inbox-modal-meta p {
    margin: 2px 0 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    line-height: 1.3;
    color: var(--cb-muted);
}

.inbox-modal-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.inbox-modal-delete,
.inbox-modal-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    border: 1px solid var(--cb-border);
    border-radius: 10px;
    background: var(--cb-surface);
    font-family: inherit;
    cursor: pointer;
    transition: background-color 0.15s, color 0.15s, border-color 0.15s;
}

.inbox-modal-delete {
    min-height: 40px;
    padding: 0 12px;
    color: var(--cb-danger-ink);
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}

.inbox-modal-delete:hover {
    background: var(--cb-danger-soft);
}

.inbox-modal-delete:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.inbox-modal-close {
    width: 40px;
    height: 40px;
    padding: 0;
    color: var(--cb-muted);
    font-size: 16px;
}

.inbox-modal-close:hover {
    background: var(--cb-light-bg);
    color: var(--cb-heading);
}

.inbox-modal-thread {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 18px 16px;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: var(--cb-light-bg);
}

.inbox-thread-state {
    margin: auto;
    padding: 24px 16px;
    text-align: center;
    color: var(--cb-muted);
    font-size: 13px;
}

.inbox-thread-state > i {
    display: block;
    margin-bottom: 8px;
    font-size: 28px;
    color: var(--cb-subtle);
}

.inbox-thread-state p {
    margin: 0;
    line-height: 1.6;
}

.inbox-thread-state .ol-btn {
    margin-top: 14px;
}

.inbox-bubble-row {
    display: flex;
    flex-direction: row;
    align-items: flex-end;
    gap: 8px;
}

.inbox-bubble-row.is-user {
    flex-direction: row-reverse;
}

.inbox-bubble-row.is-system {
    justify-content: center;
}

.inbox-bubble-avatar {
    position: relative;
    width: 34px;
    height: 34px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    overflow: hidden;
}

.inbox-bubble-avatar.is-admin {
    background: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
}

.inbox-bubble-avatar.is-user {
    background: var(--cb-primary);
    color: #ffffff;
}

.inbox-bubble-avatar img {
    position: absolute;
    inset: 0;
    z-index: 1;
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.inbox-bubble {
    max-width: min(76%, 520px);
    padding: 9px 13px;
    border: 1px solid var(--cb-border);
    border-radius: 4px 14px 14px 14px;
    background: var(--cb-surface);
    box-shadow: var(--cb-shadow);
    overflow-wrap: anywhere;
}

.inbox-bubble.is-admin {
    border-color: var(--cb-border);
}

.inbox-bubble.is-user {
    border-color: transparent;
    border-radius: 14px 4px 14px 14px;
    background: var(--cb-primary);
    color: #ffffff;
}

html.cb-dark .inbox-bubble.is-user {
    background: #0369a1;
    color: #ffffff;
}

.inbox-bubble.is-system {
    max-width: 92%;
    border-color: transparent;
    border-radius: 12px;
    background: var(--cb-border);
    box-shadow: none;
}

.inbox-bubble-text {
    margin: 0;
    font-size: 14px;
    line-height: 1.7;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.inbox-bubble.is-user .inbox-bubble-text {
    color: #ffffff;
}

.inbox-bubble-time {
    display: block;
    margin-top: 4px;
    text-align: right;
    font-size: 11px;
    line-height: 1.4;
    color: var(--cb-subtle);
    white-space: nowrap;
}

.inbox-bubble.is-user .inbox-bubble-time {
    color: rgba(255, 255, 255, 0.78);
}

.inbox-modal-composer {
    flex-shrink: 0;
    padding: 12px 16px;
    padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px));
    border-top: 1px solid var(--cb-border);
    background: var(--cb-surface);
}

.inbox-modal-feedback {
    margin-bottom: 8px;
    padding: 8px 12px;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.5;
}

.inbox-modal-feedback[hidden] {
    display: none;
}

.inbox-modal-feedback.is-error {
    border: 1px solid var(--cb-danger-soft);
    background: var(--cb-danger-soft);
    color: var(--cb-danger-ink);
}

.inbox-modal-feedback.is-success {
    border: 1px solid var(--cb-primary-soft);
    background: var(--cb-primary-tint);
    color: var(--cb-primary-dark);
}

.inbox-composer-row {
    display: flex;
    align-items: flex-end;
    gap: 10px;
}

.inbox-composer-row textarea {
    flex: 1;
    min-width: 0;
    min-height: 54px;
    max-height: 140px;
    padding: 10px 12px;
    border: 1px solid var(--cb-border-strong);
    border-radius: 11px;
    background: var(--cb-light-bg);
    color: var(--cb-heading);
    font-family: inherit;
    font-size: 14px;
    line-height: 1.6;
    resize: vertical;
    outline: none;
    transition: border-color 0.15s, box-shadow 0.15s, background-color 0.15s;
}

.inbox-composer-row textarea::placeholder {
    color: var(--cb-subtle);
}

.inbox-composer-row textarea:focus {
    border-color: var(--cb-primary);
    background: var(--cb-surface);
    box-shadow: 0 0 0 3px var(--cb-primary-tint);
}

.inbox-send-btn {
    flex: none;
    min-height: 44px;
    padding: 0 16px;
    border-radius: 11px;
    white-space: nowrap;
}

.inbox-send-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.inbox-composer-hint {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 7px;
    font-size: 11.5px;
    color: var(--cb-subtle);
}

@media (max-width: 767px) {
    .inbox-item {
        padding: 12px 14px;
    }

    .inbox-modal-overlay {
        padding: 0;
    }

    .inbox-modal {
        max-width: 100%;
        height: 100%;
        height: 100dvh;
        border: 0;
        border-radius: 0;
    }

    .inbox-modal-head {
        padding: 10px 12px;
    }

    .inbox-modal-delete span {
        display: none;
    }

    .inbox-modal-thread {
        padding: 14px 12px;
        gap: 12px;
    }

    .inbox-bubble {
        max-width: calc(100% - 44px);
    }

    .inbox-bubble.is-system {
        max-width: 92%;
    }

    .inbox-modal-composer {
        padding: 10px 12px;
        padding-bottom: calc(10px + env(safe-area-inset-bottom, 0px));
    }

    .inbox-composer-row {
        gap: 8px;
    }

    .inbox-send-btn {
        padding: 0 14px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .inbox-modal-overlay.is-open,
    .inbox-modal-overlay.is-open .inbox-modal {
        animation: none;
    }
}
</style>

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 32%; left: 82%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-comments-o"></i> 消息中心</span>
            <h1>消息</h1>
            <p>在这里查看系统通知，并与管理员像聊天一样沟通。</p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip<?php echo $unreadCount ? ' ol-chip--brand' : ''; ?>" id="inbox-hero-chip"><b id="inbox-hero-unread"><?php echo $unreadCount; ?></b> 条未读</span>
        </div>
    </div>
</section>

<main class="cb-content">
    <?php if ($flash): ?>
    <div class="ol-alert"><i class="fa fa-check-circle"></i> <?php echo htmlspecialchars($flash); ?></div>
    <?php endif; ?>

    <details class="inbox-compose" id="inbox-compose"<?php echo ($conversationCount === 0 || $flash !== '') ? ' open' : ''; ?>>
        <summary><span class="ol-card-icon"><i class="fa fa-pencil"></i></span> 写消息给管理员</summary>
        <form class="inbox-compose-form" id="inbox-compose-form" method="post">
            <input type="hidden" name="action" value="compose">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
            <div class="inbox-modal-feedback" id="inbox-compose-feedback" hidden></div>
            <input name="subject" id="inbox-compose-subject" maxlength="100" required placeholder="消息主题">
            <textarea name="content" id="inbox-compose-content" maxlength="2000" required placeholder="请输入你想咨询或补充的内容"></textarea>
            <div><button type="submit" class="ol-btn ol-btn--primary" id="inbox-compose-submit"><i class="fa fa-paper-plane"></i> 发送消息</button></div>
        </form>
    </details>

    <section class="inbox-card">
        <div class="inbox-card-head">
            <span class="ol-card-icon"><i class="fa fa-envelope-o"></i></span>
            <h2>消息列表</h2>
            <span class="ol-chip" id="inbox-list-count"><?php echo $conversationCount; ?></span>
        </div>
        <div class="inbox-rows" id="inbox-rows"<?php echo $conversations ? '' : ' hidden'; ?>>
            <?php foreach ($conversations as $conversation): ?>
            <a class="inbox-item<?php echo $conversation['unread'] ? ' is-unread' : ''; ?>"
               href="?id=<?php echo intval($conversation['id']); ?>"
               data-id="<?php echo intval($conversation['id']); ?>"
               data-unread="<?php echo $conversation['unread'] ? '1' : '0'; ?>">
                <span class="inbox-avatar" aria-hidden="true">
                    <img src="<?php echo htmlspecialchars($conversation['avatar_url'] !== '' ? $conversation['avatar_url'] : $defaultAvatar, ENT_QUOTES, 'UTF-8'); ?>" alt="" onerror="this.onerror=null;this.src='<?php echo $defaultAvatar; ?>';this.onerror=this.remove.bind(this)">
                    <span><?php echo htmlspecialchars($conversation['avatar_char'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php if ($conversation['unread']): ?><i class="inbox-unread-dot" aria-label="未读"></i><?php endif; ?>
                </span>
                <span class="inbox-item-body">
                    <span class="inbox-item-top">
                        <span class="inbox-item-title"><?php echo htmlspecialchars($conversation['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <time class="inbox-item-time" title="<?php echo htmlspecialchars($conversation['full_time'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($conversation['date'], ENT_QUOTES, 'UTF-8'); ?></time>
                    </span>
                    <span class="inbox-item-preview"><?php echo htmlspecialchars($conversation['preview'], ENT_QUOTES, 'UTF-8'); ?></span>
                </span>
            </a>
            <?php endforeach; ?>
        </div>
        <div class="ol-empty" id="inbox-empty"<?php echo $conversations ? ' hidden' : ''; ?>>
            <div class="ol-empty-icon"><i class="fa fa-comments-o"></i></div>
            <h3>还没有消息</h3>
            <p>订单审核结果、系统通知和与管理员沟通的消息会出现在这里</p>
        </div>
    </section>
</main>

<div class="inbox-modal-overlay" id="inbox-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="inbox-modal-title" hidden>
    <div class="inbox-modal" role="document">
        <div class="inbox-modal-head">
            <span class="inbox-modal-avatar" id="inbox-modal-avatar" aria-hidden="true"></span>
            <div class="inbox-modal-meta">
                <h2 id="inbox-modal-title">消息</h2>
                <p id="inbox-modal-sub"></p>
            </div>
            <div class="inbox-modal-actions">
                <button type="button" class="inbox-modal-delete" id="inbox-modal-delete"><i class="fa fa-trash-o"></i><span>删除</span></button>
                <button type="button" class="inbox-modal-close" id="inbox-modal-close" aria-label="关闭对话"><i class="fa fa-times"></i></button>
            </div>
        </div>
        <div class="inbox-modal-thread" id="inbox-modal-thread" aria-live="polite"></div>
        <form class="inbox-modal-composer" id="inbox-reply-form">
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="id" id="inbox-reply-id" value="">
            <div class="inbox-modal-feedback" id="inbox-modal-feedback" hidden></div>
            <div class="inbox-composer-row">
                <textarea id="inbox-reply-content" name="content" maxlength="2000" required placeholder="输入消息..."></textarea>
                <button type="submit" class="ol-btn ol-btn--primary inbox-send-btn" id="inbox-reply-submit"><i class="fa fa-paper-plane"></i> 发送</button>
            </div>
            <div class="inbox-composer-hint">
                <span id="inbox-char-count">0 / 2000</span>
                <span>Ctrl + Enter 快速发送</span>
            </div>
        </form>
    </div>
</div>

<script>window.CB_VERIFY = <?php echo json_encode(human_verify_client_config(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="../assets/js/verify-modal.js?v=2"></script>
<script>
(function () {
    var initialOpenId = <?php echo intval($initialOpenId); ?>;
    var initialList = <?php echo json_encode($conversations, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var defaultAvatar = <?php echo json_encode($defaultAvatar, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var rowsEl = document.getElementById('inbox-rows');
    var emptyEl = document.getElementById('inbox-empty');
    var listCountEl = document.getElementById('inbox-list-count');
    var composeEl = document.getElementById('inbox-compose');
    var composeForm = document.getElementById('inbox-compose-form');
    var composeSubmitBtn = document.getElementById('inbox-compose-submit');
    var composeFeedbackEl = document.getElementById('inbox-compose-feedback');
    var composeSubject = document.getElementById('inbox-compose-subject');
    var composeContent = document.getElementById('inbox-compose-content');
    var overlayEl = document.getElementById('inbox-modal-overlay');
    var closeBtn = document.getElementById('inbox-modal-close');
    var deleteBtn = document.getElementById('inbox-modal-delete');
    var modalAvatarEl = document.getElementById('inbox-modal-avatar');
    var modalTitleEl = document.getElementById('inbox-modal-title');
    var modalSubEl = document.getElementById('inbox-modal-sub');
    var threadEl = document.getElementById('inbox-modal-thread');
    var feedbackEl = document.getElementById('inbox-modal-feedback');
    var replyForm = document.getElementById('inbox-reply-form');
    var replyIdInput = document.getElementById('inbox-reply-id');
    var replyTextarea = document.getElementById('inbox-reply-content');
    var replySubmitBtn = document.getElementById('inbox-reply-submit');
    var charCountEl = document.getElementById('inbox-char-count');

    var currentConversationId = 0;
    var lastTriggerEl = null;
    var lastListJson = JSON.stringify(initialList || []);
    var lastThreadSignature = null;
    var lastThreadMaxId = 0;
    var conversationDeleted = false;
    var replyBusy = false;
    var composeBusy = false;
    var threadPollTimer = null;
    var listPollTimer = null;
    var THREAD_POLL_MS = 4000;
    var LIST_POLL_MS = 5000;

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

    function clearNode(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function setFeedback(type, text) {
        if (!text) {
            feedbackEl.hidden = true;
            feedbackEl.textContent = '';
            feedbackEl.className = 'inbox-modal-feedback';
            return;
        }
        feedbackEl.className = 'inbox-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        feedbackEl.textContent = text;
        feedbackEl.hidden = false;
    }

    function setComposeFeedback(type, text) {
        if (!composeFeedbackEl) {
            return;
        }
        if (!text) {
            composeFeedbackEl.hidden = true;
            composeFeedbackEl.textContent = '';
            composeFeedbackEl.className = 'inbox-modal-feedback';
            return;
        }
        composeFeedbackEl.className = 'inbox-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        composeFeedbackEl.textContent = text;
        composeFeedbackEl.hidden = false;
    }

    function renderAvatar(container, avatarUrl, avatarChar) {
        clearNode(container);
        var img = document.createElement('img');
        img.alt = '';
        img.src = avatarUrl || defaultAvatar;
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = defaultAvatar;
                return;
            }
            img.remove();
        };
        container.appendChild(img);
        container.appendChild(createEl('span', '', avatarChar || '管'));
    }

    function syncUnreadUI(count) {
        var heroUnread = document.getElementById('inbox-hero-unread');
        if (heroUnread) {
            heroUnread.textContent = String(count);
        }
        var heroChip = document.getElementById('inbox-hero-chip');
        if (heroChip) {
            heroChip.classList.toggle('ol-chip--brand', count > 0);
        }
        var navCount = document.querySelector('.cb-nav a[href*="user/inbox.php"] .cb-nav-count');
        if (navCount) {
            navCount.textContent = String(count);
            navCount.style.display = count > 0 ? '' : 'none';
        }
        var drawerLink = document.querySelector('.cb-drawer-nav a[href*="user/inbox.php"] span');
        if (drawerLink) {
            drawerLink.textContent = count > 0 ? '消息 (' + count + ')' : '消息';
        }
    }

    function buildRow(item) {
        var row = createEl('a', 'inbox-item' + (item.unread ? ' is-unread' : ''));
        row.href = '?id=' + encodeURIComponent(item.id);
        row.setAttribute('data-id', String(item.id));
        row.setAttribute('data-unread', item.unread ? '1' : '0');
        var avatar = createEl('span', 'inbox-avatar');
        avatar.setAttribute('aria-hidden', 'true');
        var img = document.createElement('img');
        img.alt = '';
        img.src = item.avatar_url || defaultAvatar;
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = defaultAvatar;
                return;
            }
            img.remove();
        };
        avatar.appendChild(img);
        avatar.appendChild(createEl('span', '', item.avatar_char || '管'));
        if (item.unread) {
            var dot = createEl('i', 'inbox-unread-dot');
            dot.setAttribute('aria-label', '未读');
            avatar.appendChild(dot);
        }
        row.appendChild(avatar);
        var body = createEl('span', 'inbox-item-body');
        var top = createEl('span', 'inbox-item-top');
        top.appendChild(createEl('span', 'inbox-item-title', item.title || '消息'));
        var timeEl = createEl('time', 'inbox-item-time', item.date || item.full_time || '');
        timeEl.title = item.full_time || item.date || '';
        top.appendChild(timeEl);
        body.appendChild(top);
        body.appendChild(createEl('span', 'inbox-item-preview', item.preview || '（空消息）'));
        row.appendChild(body);
        return row;
    }

    function updateListVisibility() {
        var count = rowsEl ? rowsEl.querySelectorAll('.inbox-item').length : 0;
        if (listCountEl) {
            listCountEl.textContent = String(count);
        }
        if (rowsEl) {
            rowsEl.hidden = count === 0;
        }
        if (emptyEl) {
            emptyEl.hidden = count > 0;
        }
    }

    function renderList(items) {
        if (!rowsEl) {
            return;
        }
        clearNode(rowsEl);
        (items || []).forEach(function (item) {
            rowsEl.appendChild(buildRow(item));
        });
        updateListVisibility();
    }

    function removeRow(convId) {
        if (!rowsEl) {
            return;
        }
        var row = rowsEl.querySelector('.inbox-item[data-id="' + convId + '"]');
        if (row) {
            row.remove();
        }
        updateListVisibility();
    }

    function refreshList() {
        return fetch('inbox.php?ajax=list', {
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
                }
                if (typeof data.unread_count === 'number') {
                    syncUnreadUI(data.unread_count);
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

    function markRowRead(convId) {
        if (!rowsEl) {
            return;
        }
        var row = rowsEl.querySelector('.inbox-item[data-id="' + convId + '"]');
        if (!row) {
            return;
        }
        row.setAttribute('data-unread', '0');
        row.classList.remove('is-unread');
        var dot = row.querySelector('.inbox-unread-dot');
        if (dot) {
            dot.remove();
        }
    }

    function renderThreadLoading() {
        clearNode(threadEl);
        var box = createEl('div', 'inbox-thread-state');
        var icon = createEl('i', 'fa fa-spinner fa-spin fa-2x');
        var text = createEl('p', '', '正在加载聊天记录...');
        box.appendChild(icon);
        box.appendChild(text);
        threadEl.appendChild(box);
    }

    function renderThreadError(message, convId) {
        clearNode(threadEl);
        var box = createEl('div', 'inbox-thread-state');
        var icon = createEl('i', 'fa fa-exclamation-circle');
        var text = createEl('p', '', message || '请检查网络后重试');
        var retryBtn = createEl('button', 'ol-btn ol-btn--secondary', '重新加载');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', function () {
            openConversation(convId, lastTriggerEl);
        });
        box.appendChild(icon);
        box.appendChild(text);
        box.appendChild(retryBtn);
        threadEl.appendChild(box);
    }

    function renderConversationDeleted() {
        clearNode(threadEl);
        var box = createEl('div', 'inbox-thread-state');
        var icon = createEl('i', 'fa fa-trash-o');
        var title = createEl('h3', '', '该对话已被删除');
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        var text = createEl('p', '', '管理员已删除该对话，请关闭窗口后重新发起对话。');
        var reinitBtn = createEl('button', 'ol-btn ol-btn--primary', '重新发起对话');
        reinitBtn.type = 'button';
        reinitBtn.addEventListener('click', function () {
            closeModal();
            openCompose();
        });
        box.appendChild(icon);
        box.appendChild(title);
        box.appendChild(text);
        box.appendChild(reinitBtn);
        threadEl.appendChild(box);
    }

    function openCompose() {
        if (composeEl) {
            composeEl.open = true;
            if (typeof composeEl.scrollIntoView === 'function') {
                composeEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
        if (composeSubject) {
            composeSubject.focus();
        }
    }

    function showConversationDeleted(convId) {
        if (!convId) {
            return;
        }
        if (currentConversationId && convId !== currentConversationId) {
            removeRow(convId);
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
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        deleteBtn.style.display = 'none';
        removeRow(convId);
    }

    function renderMessages(messages) {
        clearNode(threadEl);
        if (!messages || messages.length === 0) {
            var emptyBox = createEl('div', 'inbox-thread-state');
            emptyBox.appendChild(createEl('i', 'fa fa-comments-o'));
            emptyBox.appendChild(createEl('p', '', '暂无消息'));
            threadEl.appendChild(emptyBox);
            return;
        }
        messages.forEach(function (item) {
            var role = item.role === 'admin' ? 'admin' : (item.role === 'system' ? 'system' : 'user');
            var row = createEl('div', 'inbox-bubble-row is-' + role);
            if (role !== 'system') {
                var avatar = createEl('span', 'inbox-bubble-avatar is-' + role);
                avatar.setAttribute('aria-hidden', 'true');
                renderAvatar(avatar, item.avatar_url, item.avatar_char || (role === 'admin' ? '管' : '我'));
                row.appendChild(avatar);
            }
            var bubble = createEl('article', 'inbox-bubble is-' + role);
            bubble.appendChild(createEl('div', 'inbox-bubble-text', item.content));
            var timeEl = createEl('time', 'inbox-bubble-time', item.date || item.time || '');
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
            fetch('inbox.php?ajax=thread&id=' + encodeURIComponent(convId), {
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
                            modalTitleEl.textContent = data.conversation.title || '消息';
                            modalSubEl.textContent = data.conversation.subtitle || '';
                            renderAvatar(modalAvatarEl, data.conversation.avatar_url, data.conversation.avatar_char || '管');
                        }
                        if (typeof data.unread_count === 'number') {
                            syncUnreadUI(data.unread_count);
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
            window.history.replaceState({}, '', 'inbox.php');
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
        replyTextarea.disabled = false;
        charCountEl.textContent = '0 / 2000';
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        deleteBtn.style.display = '';
        if (replyForm) {
            replyForm.style.display = '';
        }

        var triggerAvatarUrl = '';
        var triggerAvatarChar = '管';
        if (triggerEl) {
            var rowImg = triggerEl.querySelector('.inbox-avatar img');
            var rowChar = triggerEl.querySelector('.inbox-avatar > span');
            triggerAvatarUrl = rowImg ? rowImg.getAttribute('src') || '' : '';
            triggerAvatarChar = rowChar ? rowChar.textContent : '管';
        }
        modalTitleEl.textContent = '消息';
        modalSubEl.textContent = '';
        renderAvatar(modalAvatarEl, triggerAvatarUrl, triggerAvatarChar);
        openModalShell();
        renderThreadLoading();

        fetch('inbox.php?ajax=thread&id=' + encodeURIComponent(convId), {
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
                    renderThreadError(data && data.msg ? data.msg : '加载失败', convId);
                    return;
                }
                var conv = data.conversation;
                modalTitleEl.textContent = conv.title || '消息';
                modalSubEl.textContent = conv.subtitle || '';
                renderAvatar(modalAvatarEl, conv.avatar_url, conv.avatar_char || '管');
                replyIdInput.value = String(conv.id);
                replySubmitBtn.disabled = false;
                deleteBtn.disabled = false;
                applyMessages(data.messages);
                markRowRead(conv.id);
                if (typeof data.unread_count === 'number') {
                    syncUnreadUI(data.unread_count);
                }
                scheduleThreadPoll(convId);
            })
            .catch(function () {
                if (currentConversationId === convId) {
                    renderThreadError('网络异常，未能读取聊天记录', convId);
                }
            });
    }

    if (rowsEl) {
        rowsEl.addEventListener('click', function (e) {
            var row = e.target.closest('.inbox-item');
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

    function sendReply(payload) {
        replyBusy = true;
        replySubmitBtn.disabled = true;
        var formData = new FormData(replyForm);
        formData.append('ajax', '1');
        if (payload) {
            formData.append('verify_payload', JSON.stringify(payload));
        }
        fetch('inbox.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok) {
                    replyBusy = false;
                    replySubmitBtn.disabled = false;
                    if (data && data.code === 'verify_required') {
                        openReplyVerify();
                        return;
                    }
                    if (data && data.code === 'deleted' && currentConversationId) {
                        showConversationDeleted(currentConversationId);
                        return;
                    }
                    setFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                    return;
                }
                replyBusy = false;
                replySubmitBtn.disabled = false;
                replyTextarea.value = '';
                charCountEl.textContent = '0 / 2000';
                applyMessages(data.messages);
                markRowRead(data.conversation_id);
                if (typeof data.unread_count === 'number') {
                    syncUnreadUI(data.unread_count);
                }
                setFeedback('', '');
                refreshList().catch(function () {});
            })
            .catch(function () {
                replyBusy = false;
                replySubmitBtn.disabled = false;
                setFeedback('error', '网络异常，发送失败。');
            });
    }

    function openReplyVerify() {
        if (!window.CBVerify || !window.CBVerify.isEnabled()) {
            setFeedback('error', '发送过于频繁，请稍后再试。');
            return;
        }
        replyBusy = true;
        replySubmitBtn.disabled = true;
        window.CBVerify.open({
            action: 'message',
            title: '消息发送验证',
            description: '发送较为频繁，请完成人机验证后继续发送'
        }).then(function (payload) {
            if (!payload) {
                replyBusy = false;
                replySubmitBtn.disabled = false;
                return;
            }
            sendReply(payload);
        });
    }

    if (replyForm) {
        replyForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (conversationDeleted || replyBusy) {
                return;
            }
            var text = replyTextarea.value.trim();
            if (!text) {
                setFeedback('error', '消息内容不能为空。');
                replyTextarea.focus();
                return;
            }
            setFeedback('', '');
            sendReply(null);
        });
    }

    function sendCompose(payload) {
        composeBusy = true;
        if (composeSubmitBtn) {
            composeSubmitBtn.disabled = true;
        }
        var formData = new FormData(composeForm);
        formData.append('ajax', '1');
        if (payload) {
            formData.append('verify_payload', JSON.stringify(payload));
        }
        fetch('inbox.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok) {
                    composeBusy = false;
                    if (composeSubmitBtn) {
                        composeSubmitBtn.disabled = false;
                    }
                    if (data && data.code === 'verify_required') {
                        openComposeVerify();
                        return;
                    }
                    setComposeFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                    return;
                }
                window.location.href = 'inbox.php?id=' + encodeURIComponent(data.conversation_id);
            })
            .catch(function () {
                composeBusy = false;
                if (composeSubmitBtn) {
                    composeSubmitBtn.disabled = false;
                }
                setComposeFeedback('error', '网络异常，发送失败。');
            });
    }

    function openComposeVerify() {
        if (!window.CBVerify || !window.CBVerify.isEnabled()) {
            setComposeFeedback('error', '发送过于频繁，请稍后再试。');
            return;
        }
        composeBusy = true;
        if (composeSubmitBtn) {
            composeSubmitBtn.disabled = true;
        }
        window.CBVerify.open({
            action: 'message',
            title: '消息发送验证',
            description: '发送较为频繁，请完成人机验证后继续发送'
        }).then(function (payload) {
            if (!payload) {
                composeBusy = false;
                if (composeSubmitBtn) {
                    composeSubmitBtn.disabled = false;
                }
                return;
            }
            sendCompose(payload);
        });
    }

    if (composeForm) {
        composeForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (composeBusy) {
                return;
            }
            var subjectValue = composeSubject ? composeSubject.value.trim() : '';
            var contentValue = composeContent ? composeContent.value.trim() : '';
            setComposeFeedback('', '');
            if (!subjectValue) {
                setComposeFeedback('error', '请填写消息主题。');
                if (composeSubject) {
                    composeSubject.focus();
                }
                return;
            }
            if (!contentValue) {
                setComposeFeedback('error', '消息内容不能为空。');
                if (composeContent) {
                    composeContent.focus();
                }
                return;
            }
            sendCompose(null);
        });
    }

    if (deleteBtn) {
        deleteBtn.addEventListener('click', function () {
            if (!currentConversationId || conversationDeleted) {
                return;
            }
            if (!window.confirm('确定删除这条对话？删除后将不再显示在消息列表中。')) {
                return;
            }
            deleteBtn.disabled = true;
            var convId = currentConversationId;
            var formData = new FormData();
            formData.append('action', 'delete');
            formData.append('csrf_token', replyForm.querySelector('input[name="csrf_token"]').value);
            formData.append('id', String(convId));
            formData.append('ajax', '1');

            fetch('inbox.php', {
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
                    if (typeof data.unread_count === 'number') {
                        syncUnreadUI(data.unread_count);
                    }
                    refreshList().catch(function () {});
                })
                .catch(function () {
                    deleteBtn.disabled = false;
                    setFeedback('error', '网络异常，删除失败。');
                });
        });
    }

    if (initialOpenId > 0 && rowsEl) {
        var initialRow = rowsEl.querySelector('.inbox-item[data-id="' + initialOpenId + '"]');
        if (initialRow) {
            openConversation(initialOpenId, initialRow);
        }
    }

    updateListVisibility();
    scheduleListPoll();
})();
</script>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
</body>
</html>
