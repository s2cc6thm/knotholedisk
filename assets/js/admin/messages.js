(function (window, document) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const shared = window.MessageUtils;
    const config = window.ADMIN_MESSAGES || {};

    function get(id) {
        return document.getElementById(id);
    }

    const dom = {
        searchInput: get('msg-search'),
        clearSearchBtn: get('msg-search-clear'),
        filterButtons: Array.prototype.slice.call(document.querySelectorAll('.msg-filter-btn')),
        listSectionEl: get('msg-list-section'),
        listEl: get('msg-list'),
        emptyPanelEl: get('msg-empty-panel'),
        filterEmptyEl: get('msg-filter-empty'),
        resetFiltersBtn: get('msg-reset-filters'),
        countAllEl: get('msg-count-all'),
        countUnreadEl: get('msg-count-unread'),
        overlayEl: get('msg-modal-overlay'),
        closeBtn: get('msg-modal-close'),
        modalAvatarEl: get('msg-modal-avatar'),
        modalTitleEl: get('msg-modal-name'),
        modalSubEl: get('msg-modal-sub'),
        threadEl: get('msg-modal-thread'),
        feedbackEl: get('msg-modal-feedback'),
        replyForm: get('msg-reply-form'),
        replyIdInput: get('msg-reply-id'),
        replyTextarea: get('msg-reply-content'),
        replySubmitBtn: get('msg-reply-submit'),
        charCountEl: get('msg-char-count'),
        deleteForm: get('msg-delete-form'),
        deleteIdInput: get('msg-delete-id'),
        deleteBtn: get('msg-delete-btn')
    };

    function syncUnread(count) {
        if (dom.countUnreadEl) {
            dom.countUnreadEl.textContent = String(count);
        }
    }

    KD.adminMessages = shared.app.createMessagingApp({
        mode: 'admin',
        pageUrl: 'messages.php',
        dom: dom,
        initialOpenId: Number(config.initialOpenId) || 0,
        initialList: config.initialList || [],
        defaultAvatar: '../assets/img/avatar.png',
        rowAvatarFallbackChar: '用',
        threadAvatarFallbackChar: '用',
        initialModalTitle: '对话详情',
        loadErrorMessage: '会话加载失败',
        networkErrorMessage: '网络异常，未能读取会话内容',
        emptyReplyMessage: '回复内容不能为空。',
        deletePrompt: '确定删除这个会话？删除后将从消息列表移除。',
        classes: {
            feedback: 'msg-modal-feedback',
            row: 'msg-row',
            rowUnread: 'is-unread',
            avatar: 'msg-avatar',
            unreadDot: 'msg-unread-dot',
            rowBody: 'msg-row-body',
            rowTop: '',
            rowTitle: '',
            rowName: 'msg-row-name',
            rowTime: 'msg-row-date',
            rowPreview: 'msg-row-preview',
            bubbleRow: 'msg-bubble-row',
            bubbleAvatar: 'msg-bubble-avatar',
            bubble: 'msg-bubble',
            bubbleText: 'msg-bubble-text',
            bubbleTime: 'msg-bubble-time'
        },
        rowLayout: 'admin',
        searchAttr: 'data-search',
        threadState: {
            boxClass: 'msg-thread-state',
            wrapStateIcon: true,
            iconWrapClass: 'empty-state-icon is-danger',
            iconWrapStyle: { margin: '0 auto 12px' },
            titleStyle: { fontSize: '15px', margin: '0 0 6px' },
            stateDescStyle: { margin: '0' },
            loadingIcon: 'fa fa-spinner fa-spin fa-2x',
            loadingText: '正在加载对话记录...',
            loadingTextStyle: { marginTop: '12px' },
            emptyIcon: 'fa fa-comments-o',
            emptyText: '暂无对话记录',
            errorIcon: 'fa fa-exclamation-circle',
            errorTitle: '加载会话失败',
            errorDefaultMessage: '请检查网络后重试',
            errorButtonLabel: '重新加载',
            errorButtonClass: 'btn btn-default',
            deletedIcon: 'fa fa-trash-o',
            deletedTitle: '该对话已删除',
            deletedDesc: '用户已删除该对话，无法继续回复。请关闭窗口，等待用户重新发起对话。',
            deletedButtonLabel: '关闭窗口',
            deletedButtonClass: 'btn btn-default',
            deletedAction: 'close'
        },
        endpoints: {
            list: 'messages.php?ajax=list',
            thread: function (convId) {
                return 'messages.php?ajax=thread&id=' + encodeURIComponent(convId);
            },
            post: 'messages.php'
        },
        verify: null,
        threadCharForRole: function (role) {
            return role === 'user' ? '用' : '管';
        },
        conversationMeta: function (conversation) {
            return {
                title: '对话详情',
                subtitle: '',
                avatarChar: conversation.avatar_char || '用',
                replyId: conversation.reply_target_id || conversation.id,
                deleteId: conversation.id
            };
        },
        buildDeleteFormData: function () {
            return new FormData();
        },
        syncUnread: syncUnread
    });

    shared.utils.bindAvatarFallbackImages(document);

    if (KD.adminMessages) {
        KD.adminMessages.initList();
        KD.adminMessages.initThread();
        KD.adminMessages.initCompose();
        KD.adminMessages.start();
    }
})(window, document);
