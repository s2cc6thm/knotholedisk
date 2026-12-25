(function (window, document) {
    'use strict';

    window.KD = window.KD || {};

    const shared = window.MessageUtils;
    const createEl = shared.createEl;
    const clearNode = shared.clearNode;
    const inboxData = window.INBOX_DATA || {};

    const dom = {
        rowsEl: document.getElementById('inbox-rows'),
        emptyEl: document.getElementById('inbox-empty'),
        listCountEl: document.getElementById('inbox-list-count'),
        composeEl: document.getElementById('inbox-compose'),
        composeForm: document.getElementById('inbox-compose-form'),
        composeSubmitBtn: document.getElementById('inbox-compose-submit'),
        composeFeedbackEl: document.getElementById('inbox-compose-feedback'),
        composeSubject: document.getElementById('inbox-compose-subject'),
        composeContent: document.getElementById('inbox-compose-content'),
        overlayEl: document.getElementById('inbox-modal-overlay'),
        closeBtn: document.getElementById('inbox-modal-close'),
        deleteBtn: document.getElementById('inbox-modal-delete'),
        modalAvatarEl: document.getElementById('inbox-modal-avatar'),
        modalTitleEl: document.getElementById('inbox-modal-title'),
        modalSubEl: document.getElementById('inbox-modal-sub'),
        threadEl: document.getElementById('inbox-modal-thread'),
        feedbackEl: document.getElementById('inbox-modal-feedback'),
        replyForm: document.getElementById('inbox-reply-form'),
        replyIdInput: document.getElementById('inbox-reply-id'),
        replyTextarea: document.getElementById('inbox-reply-content'),
        replySubmitBtn: document.getElementById('inbox-reply-submit'),
        charCountEl: document.getElementById('inbox-char-count')
    };

    const state = {
        initialOpenId: inboxData.initialOpenId || 0,
        defaultAvatar: inboxData.defaultAvatar || '',
        currentConversationId: 0,
        lastTriggerEl: null,
        lastListJson: JSON.stringify(inboxData.initialList || []),
        lastThreadSignature: null,
        lastThreadMaxId: 0,
        conversationDeleted: false,
        replyBusy: false,
        composeBusy: false,
        threadPollTimer: null,
        listPollTimer: null
    };

    const THREAD_POLL_MS = 4000;
    const LIST_POLL_MS = 5000;

    function setFeedback(type, text) {
        if (!dom.feedbackEl) return;
        if (!text) {
            dom.feedbackEl.hidden = true;
            dom.feedbackEl.textContent = '';
            dom.feedbackEl.className = 'inbox-modal-feedback';
            return;
        }
        dom.feedbackEl.className = 'inbox-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        dom.feedbackEl.textContent = text;
        dom.feedbackEl.hidden = false;
    }

    function setComposeFeedback(type, text) {
        if (!dom.composeFeedbackEl) return;
        if (!text) {
            dom.composeFeedbackEl.hidden = true;
            dom.composeFeedbackEl.textContent = '';
            dom.composeFeedbackEl.className = 'inbox-modal-feedback';
            return;
        }
        dom.composeFeedbackEl.className = 'inbox-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        dom.composeFeedbackEl.textContent = text;
        dom.composeFeedbackEl.hidden = false;
    }

    function createAvatarImage(avatarUrl) {
        return shared.createAvatarImage(avatarUrl, state.defaultAvatar);
    }

    function renderAvatar(container, avatarUrl, avatarChar) {
        clearNode(container);
        container.appendChild(createAvatarImage(avatarUrl));
        container.appendChild(createEl('span', '', avatarChar || '管'));
    }

    function syncUnreadUI(count) {
        const heroUnread = document.getElementById('inbox-hero-unread');
        if (heroUnread) {
            heroUnread.textContent = String(count);
        }
        const heroChip = document.getElementById('inbox-hero-chip');
        if (heroChip) {
            heroChip.classList.toggle('ol-chip--brand', count > 0);
        }
        const navCount = document.querySelector('.cb-nav a[href*="user/inbox.php"] .cb-nav-count');
        if (navCount) {
            navCount.textContent = String(count);
            navCount.style.display = count > 0 ? '' : 'none';
        }
        const drawerLink = document.querySelector('.cb-drawer-nav a[href*="user/inbox.php"] span');
        if (drawerLink) {
            drawerLink.textContent = count > 0 ? '消息 (' + count + ')' : '消息';
        }
    }

    window.KD.inbox = {
        dom: dom,
        state: state,
        THREAD_POLL_MS: THREAD_POLL_MS,
        LIST_POLL_MS: LIST_POLL_MS,
        clearNode: clearNode,
        setFeedback: setFeedback,
        setComposeFeedback: setComposeFeedback,
        createAvatarImage: createAvatarImage,
        renderAvatar: renderAvatar,
        syncUnreadUI: syncUnreadUI
    };
})(window, document);
