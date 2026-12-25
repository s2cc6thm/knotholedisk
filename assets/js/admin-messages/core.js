(function (window, document) {
    'use strict';

    window.KD = window.KD || {};

    const shared = window.MessageUtils;
    const createEl = shared.createEl;
    const clearNode = shared.clearNode;
    const config = window.ADMIN_MESSAGES || {};

    const dom = {
        searchInput: document.getElementById('msg-search'),
        clearSearchBtn: document.getElementById('msg-search-clear'),
        filterButtons: Array.prototype.slice.call(document.querySelectorAll('.msg-filter-btn')),
        listSectionEl: document.getElementById('msg-list-section'),
        listEl: document.getElementById('msg-list'),
        emptyPanelEl: document.getElementById('msg-empty-panel'),
        filterEmptyEl: document.getElementById('msg-filter-empty'),
        resetFiltersBtn: document.getElementById('msg-reset-filters'),
        countAllEl: document.getElementById('msg-count-all'),
        countUnreadEl: document.getElementById('msg-count-unread'),
        overlayEl: document.getElementById('msg-modal-overlay'),
        closeBtn: document.getElementById('msg-modal-close'),
        modalAvatarEl: document.getElementById('msg-modal-avatar'),
        modalNameEl: document.getElementById('msg-modal-name'),
        modalSubEl: document.getElementById('msg-modal-sub'),
        threadEl: document.getElementById('msg-modal-thread'),
        feedbackEl: document.getElementById('msg-modal-feedback'),
        replyForm: document.getElementById('msg-reply-form'),
        replyIdInput: document.getElementById('msg-reply-id'),
        replyTextarea: document.getElementById('msg-reply-content'),
        replySubmitBtn: document.getElementById('msg-reply-submit'),
        charCountEl: document.getElementById('msg-char-count'),
        deleteForm: document.getElementById('msg-delete-form'),
        deleteIdInput: document.getElementById('msg-delete-id'),
        deleteBtn: document.getElementById('msg-delete-btn')
    };

    const state = {
        initialOpenId: config.initialOpenId || 0,
        activeFilter: 'all',
        currentConversationId: 0,
        lastTriggerEl: null,
        lastListJson: JSON.stringify(config.initialList || []),
        lastThreadSignature: null,
        lastThreadMaxId: 0,
        conversationDeleted: false,
        replyBusy: false,
        threadPollTimer: null,
        listPollTimer: null
    };

    const DEFAULT_AVATAR = '../assets/img/avatar.png';
    const THREAD_POLL_MS = 4000;
    const LIST_POLL_MS = 5000;

    function getRows() {
        return dom.listEl ? Array.prototype.slice.call(dom.listEl.querySelectorAll('.msg-row')) : [];
    }

    function setFeedback(type, text) {
        if (!dom.feedbackEl) return;
        if (!text) {
            dom.feedbackEl.hidden = true;
            dom.feedbackEl.textContent = '';
            dom.feedbackEl.className = 'msg-modal-feedback';
            return;
        }
        dom.feedbackEl.className = 'msg-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        dom.feedbackEl.textContent = text;
        dom.feedbackEl.hidden = false;
    }

    function createAvatarImage(avatarUrl) {
        return shared.createAvatarImage(avatarUrl, DEFAULT_AVATAR);
    }

    function renderAvatar(container, avatarUrl, avatarChar) {
        clearNode(container);
        container.appendChild(createAvatarImage(avatarUrl));
        container.appendChild(createEl('span', '', avatarChar || '用'));
    }

    window.KD.adminMessages = {
        dom: dom,
        state: state,
        THREAD_POLL_MS: THREAD_POLL_MS,
        LIST_POLL_MS: LIST_POLL_MS,
        clearNode: clearNode,
        getRows: getRows,
        setFeedback: setFeedback,
        createAvatarImage: createAvatarImage,
        renderAvatar: renderAvatar
    };
})(window, document);
