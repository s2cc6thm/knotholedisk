(function (window, document) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const shared = window.MessageUtils;
    const data = window.INBOX_DATA || {};
    const defaultAvatar = data.defaultAvatar || '../assets/img/avatar.png';

    function get(id) {
        return document.getElementById(id);
    }

    function syncUnread(count) {
        const heroUnread = get('inbox-hero-unread');
        if (heroUnread) {
            heroUnread.textContent = String(count);
        }
        const heroChip = get('inbox-hero-chip');
        if (heroChip) {
            heroChip.classList.toggle('ol-chip--brand', count > 0);
        }
        const navLink = document.querySelector('.cb-nav a[href*="user/inbox.php"]');
        let navCount = navLink ? navLink.querySelector('.cb-nav-count') : null;
        if (navLink && !navCount && count > 0) {
            navCount = document.createElement('span');
            navCount.className = 'cb-nav-count';
            navLink.appendChild(navCount);
        }
        if (navCount) {
            navCount.textContent = String(count);
            navCount.style.display = count > 0 ? '' : 'none';
        }
        const drawerLink = document.querySelector('.cb-drawer-nav a[href*="user/inbox.php"] span');
        if (drawerLink) {
            drawerLink.textContent = count > 0 ? '消息 (' + count + ')' : '消息';
        }
    }

    function buildDeleteFormData(convId) {
        const formData = new FormData();
        const csrfInput = document.querySelector('#inbox-reply-form input[name="csrf_token"]');
        formData.append('action', 'delete');
        formData.append('csrf_token', csrfInput ? csrfInput.value : '');
        formData.append('id', String(convId));
        formData.append('ajax', '1');
        return formData;
    }

    KD.inbox = shared.app.createMessagingApp({
        mode: 'user',
        pageUrl: 'inbox.php',
        dom: {
            listEl: get('inbox-rows'),
            emptyEl: get('inbox-empty'),
            listCountEl: get('inbox-list-count'),
            composeEl: get('inbox-compose'),
            composeForm: get('inbox-compose-form'),
            composeSubmitBtn: get('inbox-compose-submit'),
            composeFeedbackEl: get('inbox-compose-feedback'),
            composeSubject: get('inbox-compose-subject'),
            composeContent: get('inbox-compose-content'),
            overlayEl: get('inbox-modal-overlay'),
            closeBtn: get('inbox-modal-close'),
            deleteBtn: get('inbox-modal-delete'),
            modalAvatarEl: get('inbox-modal-avatar'),
            modalTitleEl: get('inbox-modal-title'),
            modalSubEl: get('inbox-modal-sub'),
            threadEl: get('inbox-modal-thread'),
            feedbackEl: get('inbox-modal-feedback'),
            replyForm: get('inbox-reply-form'),
            replyIdInput: get('inbox-reply-id'),
            replyTextarea: get('inbox-reply-content'),
            replySubmitBtn: get('inbox-reply-submit'),
            charCountEl: get('inbox-char-count')
        },
        initialOpenId: Number(data.initialOpenId) || 0,
        initialList: data.initialList || [],
        defaultAvatar: defaultAvatar,
        rowAvatarFallbackChar: '管',
        threadAvatarFallbackChar: '管',
        initialModalTitle: '消息',
        loadErrorMessage: '加载失败',
        networkErrorMessage: '网络异常，未能读取聊天记录',
        emptyReplyMessage: '消息内容不能为空。',
        deletePrompt: '确定删除这条对话？删除后将不再显示在消息列表中。',
        classes: {
            feedback: 'inbox-modal-feedback',
            row: 'inbox-item',
            rowUnread: 'is-unread',
            avatar: 'inbox-avatar',
            unreadDot: 'inbox-unread-dot',
            rowBody: 'inbox-item-body',
            rowTop: 'inbox-item-top',
            rowTitle: 'inbox-item-title',
            rowTime: 'inbox-item-time',
            rowPreview: 'inbox-item-preview',
            bubbleRow: 'inbox-bubble-row',
            bubbleAvatar: 'inbox-bubble-avatar',
            bubble: 'inbox-bubble',
            bubbleText: 'inbox-bubble-text',
            bubbleTime: 'inbox-bubble-time'
        },
        rowLayout: 'user',
        threadState: {
            boxClass: 'inbox-thread-state',
            wrapStateIcon: false,
            iconWrapClass: '',
            iconWrapStyle: null,
            titleStyle: { fontSize: '15px', margin: '0 0 6px' },
            stateDescStyle: null,
            loadingIcon: 'fa fa-spinner fa-spin fa-2x',
            loadingText: '正在加载聊天记录...',
            loadingTextStyle: null,
            emptyIcon: 'fa fa-comments-o',
            emptyText: '暂无消息',
            errorIcon: 'fa fa-exclamation-circle',
            errorTitle: '',
            errorDefaultMessage: '请检查网络后重试',
            errorButtonLabel: '重新加载',
            errorButtonClass: 'ol-btn ol-btn--secondary',
            deletedIcon: 'fa fa-trash-o',
            deletedTitle: '该对话已被删除',
            deletedDesc: '管理员已删除该对话，请关闭窗口后重新发起对话。',
            deletedButtonLabel: '重新发起对话',
            deletedButtonClass: 'ol-btn ol-btn--primary',
            deletedAction: 'compose'
        },
        endpoints: {
            list: 'inbox.php?ajax=list',
            thread: function (convId) {
                return 'inbox.php?ajax=thread&id=' + encodeURIComponent(convId);
            },
            post: 'inbox.php'
        },
        verify: {
            action: 'message',
            title: '消息发送验证',
            description: '发送较为频繁，请完成人机验证后继续发送'
        },
        threadCharForRole: function (role) {
            return role === 'admin' ? '管' : '我';
        },
        conversationMeta: function (conversation) {
            return {
                title: conversation.title || '消息',
                subtitle: conversation.subtitle || '',
                avatarChar: conversation.avatar_char || '管',
                replyId: conversation.id
            };
        },
        buildDeleteFormData: buildDeleteFormData,
        syncUnread: syncUnread
    });

    if (KD.inbox) {
        KD.inbox.initList();
        KD.inbox.initThread();
        KD.inbox.initCompose();
        KD.inbox.start();
    }
})(window, document);
