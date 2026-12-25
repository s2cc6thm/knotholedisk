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

function admin_msg_post_text(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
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
    foreach ($conversations as &$item) {
        $item['avatar_url'] = admin_msg_avatar_url($item['faceimg'] ?? '');
        $item['avatar_char'] = admin_msg_avatar_char((string)$item['display_name']);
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
            'avatar_url' => (string)($conversation['avatar_url'] ?? ''),
            'avatar_char' => (string)($conversation['avatar_char'] ?? '用'),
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
            $text = admin_msg_post_text($_POST, 'content');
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
                if (marketplace_add_message($userId, 'user', $replyTitle, $text, 'admin', 0, intval($target['id'])) === false) {
                    $flash = '回复发送失败，请稍后重试。';
                    if ($isAjax) {
                        admin_msg_json(['ok' => false, 'msg' => $flash], 500);
                    }
                } else {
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

$pageCss = ['admin-messages.css'];
include './head.php';
?>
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
                        <img src="<?php echo htmlspecialchars(($conversation['avatar_url'] ?? '') !== '' ? $conversation['avatar_url'] : '../assets/img/avatar.png', ENT_QUOTES, 'UTF-8'); ?>" alt="" onerror="this.onerror=null;this.src='../assets/img/avatar.png';this.onerror=this.remove.bind(this)">
                        <span><?php echo htmlspecialchars($conversation['avatar_char'] ?? '用', ENT_QUOTES, 'UTF-8'); ?></span>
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

<script>window.ADMIN_MESSAGES = {
    initialOpenId: <?php echo intval($initialOpenId); ?>,
    initialList: <?php echo json_encode($initialListItems, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
};</script>
<script src="<?php echo asset_url('js/message-utils.js', '../assets/'); ?>"></script>
<script src="<?php echo asset_url('js/admin-messages.js', '../assets/'); ?>"></script>
</body>
</html>
