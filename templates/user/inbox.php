<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrf'] ?? '');
    $flash = (string) ($data['flash'] ?? '');
    $conversations = is_array($data['conversations'] ?? null) ? $data['conversations'] : [];
    $conversationCount = intval($data['conversationCount'] ?? count($conversations));
    $unreadCount = intval($data['unreadCount'] ?? 0);
    $initialOpenId = intval($data['initialOpenId'] ?? 0);
    $defaultAvatar = (string) ($data['defaultAvatar'] ?? '../assets/img/avatar.png');
    $composeOpen = !empty($data['composeOpen']);
    $verifyConfig = is_array($data['verifyConfig'] ?? null) ? $data['verifyConfig'] : [];
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-5"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-comments-o"></i> 消息中心</span>
            <h1>消息</h1>
            <p>在这里查看系统通知，并与管理员像聊天一样沟通。</p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip<?= $unreadCount > 0 ? ' ol-chip--brand' : '' ?>" id="inbox-hero-chip"><b id="inbox-hero-unread"><?= $unreadCount ?></b> 条未读</span>
        </div>
    </div>
</section>
<main class="cb-content">
    <?php if ($flash !== ''): ?>
    <div class="ol-alert"><i class="fa fa-check-circle"></i> <?= View::e($flash) ?></div>
    <?php endif; ?>
    <details class="inbox-compose" id="inbox-compose"<?= $composeOpen ? ' open' : '' ?>>
        <summary><span class="ol-card-icon"><i class="fa fa-pencil"></i></span> 写消息给管理员</summary>
        <form class="inbox-compose-form" id="inbox-compose-form" method="post">
            <input type="hidden" name="action" value="compose">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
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
            <span class="ol-chip" id="inbox-list-count"><?= $conversationCount ?></span>
        </div>
        <div class="inbox-rows" id="inbox-rows"<?= $conversations === [] ? ' hidden' : '' ?>>
            <?php foreach ($conversations as $conversation): ?>
            <?php
            if (!is_array($conversation)) {
                continue;
            }
            $conversationId = intval($conversation['id'] ?? 0);
            $isUnread = !empty($conversation['unread']);
            $avatarUrl = (string) ($conversation['avatar_url'] ?? '');
            if ($avatarUrl === '') {
                $avatarUrl = $defaultAvatar;
            }
            $title = (string) ($conversation['title'] ?? '');
            $fullTime = (string) ($conversation['full_time'] ?? '');
            $date = (string) ($conversation['date'] ?? '');
            $preview = (string) ($conversation['preview'] ?? '');
            $avatarChar = (string) ($conversation['avatar_char'] ?? '');
            ?>
            <a class="inbox-item<?= $isUnread ? ' is-unread' : '' ?>" href="?id=<?= $conversationId ?>" data-id="<?= $conversationId ?>" data-unread="<?= $isUnread ? '1' : '0' ?>">
                <span class="inbox-avatar" aria-hidden="true">
                    <img src="<?= View::e($avatarUrl) ?>" alt="" data-avatar-fallback="<?= View::e($defaultAvatar) ?>">
                    <span><?= View::e($avatarChar) ?></span>
                    <?php if ($isUnread): ?><i class="inbox-unread-dot" aria-label="未读"></i><?php endif; ?>
                </span>
                <span class="inbox-item-body">
                    <span class="inbox-item-top">
                        <span class="inbox-item-title"><?= View::e($title) ?></span>
                        <time class="inbox-item-time" title="<?= View::e($fullTime) ?>"><?= View::e($date) ?></time>
                    </span>
                    <span class="inbox-item-preview"><?= View::e($preview) ?></span>
                </span>
            </a>
            <?php endforeach; ?>
        </div>
        <div class="ol-empty" id="inbox-empty"<?= $conversations === [] ? '' : ' hidden' ?>>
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
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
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
<script type="application/json" id="page-data"><?= json_encode([
    'verify' => $verifyConfig,
    'inboxData' => [
        'initialOpenId' => $initialOpenId,
        'initialList' => $conversations,
        'defaultAvatar' => $defaultAvatar,
    ],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php
};
