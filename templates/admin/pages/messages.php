<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $flash = (string) ($data['flash'] ?? '');
    $csrf = (string) ($data['csrf'] ?? '');
    $listItems = is_array($data['listItems'] ?? null) ? $data['listItems'] : [];
    $totalCount = (int) ($data['totalCount'] ?? 0);
    $unreadCount = (int) ($data['unreadCount'] ?? 0);
    $initialOpenId = (int) ($data['initialOpenId'] ?? 0);
    $messagesJson = json_encode(
        ['initialOpenId' => $initialOpenId, 'initialList' => $listItems],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-envelope"></i></div>
            <h1>用户消息</h1>
        </div>
    </div>
    <?php if ($flash !== ''): ?>
    <div class="alert alert-info" role="status"><i class="fa fa-info-circle"></i> <span><?= View::e($flash) ?></span></div>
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
                    <button type="button" class="msg-filter-btn is-active" data-filter="all" aria-pressed="true">全部 <span class="msg-filter-count" id="msg-count-all"><?= $totalCount ?></span></button>
                    <button type="button" class="msg-filter-btn" data-filter="unread" aria-pressed="false">未读 <span class="msg-filter-count" id="msg-count-unread"><?= $unreadCount ?></span></button>
                </div>
            </div>
        </div>
        <div class="table-section" id="msg-list-section"<?= $listItems !== [] ? '' : ' hidden' ?>>
            <div class="msg-list" id="msg-list">
                <?php foreach ($listItems as $item): ?>
                <a class="msg-row<?= !empty($item['unread']) ? ' is-unread' : '' ?>"
                   href="?id=<?= intval($item['id'] ?? 0) ?>"
                   data-id="<?= intval($item['id'] ?? 0) ?>"
                   data-unread="<?= !empty($item['unread']) ? '1' : '0' ?>"
                   data-search="<?= View::e($item['search'] ?? '') ?>">
                    <span class="msg-avatar" aria-hidden="true">
                        <img src="<?= View::e(($item['avatar_url'] ?? '') !== '' ? (string) $item['avatar_url'] : '../assets/img/avatar.png') ?>" alt="" onerror="this.onerror=null;this.src='../assets/img/avatar.png';this.onerror=this.remove.bind(this)">
                        <span><?= View::e($item['avatar_char'] ?? '用') ?></span>
                        <?php if (!empty($item['unread'])): ?><i class="msg-unread-dot" aria-label="未读"></i><?php endif; ?>
                    </span>
                    <span class="msg-row-body">
                        <span class="msg-row-name"><?= View::e($item['display_name'] ?? '') ?></span>
                        <span class="msg-row-preview"><?= View::e($item['preview'] ?? '') ?></span>
                        <time class="msg-row-date" title="<?= View::e($item['full_time'] ?? '') ?>"><?= View::e($item['date'] ?? '') ?></time>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="empty-state msg-empty-panel table-section" id="msg-empty-panel"<?= $listItems === [] ? '' : ' hidden' ?>>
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
                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="id" id="msg-delete-id" value="">
                    <button type="submit" class="msg-modal-delete" id="msg-delete-btn"><i class="fa fa-trash-o"></i> 删除</button>
                </form>
                <button type="button" class="msg-modal-close" id="msg-modal-close" aria-label="关闭对话"><i class="fa fa-times"></i></button>
            </div>
        </div>
        <div class="msg-modal-thread" id="msg-modal-thread" aria-live="polite"></div>
        <form method="post" class="msg-modal-composer" id="msg-reply-form">
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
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
<script type="application/json" data-global="ADMIN_MESSAGES"><?= $messagesJson ?></script>
<?php
};
