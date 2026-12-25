<?php
require_once __DIR__ . '/../includes/common.php';
if (!$islogin2) {
    $isAjaxRequest = isset($_GET['ajax']) || (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['ajax'] ?? '') === '1');
    if ($isAjaxRequest) {
        header('Content-Type: application/json; charset=UTF-8');
        http_response_code(401);
        echo json_encode(['ok' => false, 'msg' => '登录状态已失效，请重新登录后重试。'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        exit;
    }
    header('Location: login.php');
    exit;
}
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

function inbox_post_text(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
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
            $subject = inbox_post_text($_POST, 'subject');
            $text = inbox_post_text($_POST, 'content');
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
            $text = inbox_post_text($_POST, 'content');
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
$pageCss = ['inbox.css'];
include SYSTEM_ROOT . 'header.php';
?>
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
<script src="<?php echo asset_url('js/verify.js', '../assets/'); ?>"></script>
<script>window.INBOX_DATA = {
    initialOpenId: <?php echo intval($initialOpenId); ?>,
    initialList: <?php echo json_encode($conversations, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    defaultAvatar: <?php echo json_encode($defaultAvatar, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
};</script>
<script src="<?php echo asset_url('js/message-utils.js', $assetPrefix); ?>"></script>
<script src="<?php echo asset_url('js/inbox.js', $assetPrefix); ?>"></script>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
</body>
</html>
