(function (window, document) {
    'use strict';

    const MU = window.MessageUtils = window.MessageUtils || {};
    const api = MU.api;
    const utils = MU.utils;

    function createMessagingApp(config) {
        const cfg = config;
        const dom = cfg.dom;
        const classes = cfg.classes;
        const threadState = cfg.threadState;
        const state = Object.assign({
            activeFilter: 'all',
            currentConversationId: 0,
            lastTriggerEl: null,
            lastListJson: JSON.stringify(cfg.initialList || []),
            lastThreadSignature: null,
            lastThreadMaxId: 0,
            conversationDeleted: false,
            replyBusy: false,
            composeBusy: false,
            threadPollTimer: null,
            listPollTimer: null
        }, cfg.state || {});

        const LIST_POLL_MS = cfg.listPollMs || 5000;
        const THREAD_POLL_MS = cfg.threadPollMs || 4000;
        let threadPollConversationId = 0;

        function rowSelector() {
            return '.' + classes.row;
        }

        function getRows() {
            if (!dom.listEl) {
                return [];
            }
            return Array.prototype.slice.call(dom.listEl.querySelectorAll(rowSelector()));
        }

        function getRow(convId) {
            if (!dom.listEl) {
                return null;
            }
            return dom.listEl.querySelector(rowSelector() + '[data-id="' + convId + '"]');
        }

        function syncUnread(count) {
            if (typeof cfg.syncUnread === 'function') {
                cfg.syncUnread(count);
            }
        }

        function refreshAfterRowChange() {
            if (cfg.mode === 'admin') {
                syncCounts();
                updateFilterView();
                return;
            }
            updateUserListVisibility();
        }

        function syncCounts() {
            const rows = getRows();
            let unread = 0;
            rows.forEach(function (row) {
                if (row.getAttribute('data-unread') === '1') {
                    unread++;
                }
            });
            utils.setText(dom.countAllEl, String(rows.length));
            utils.setText(dom.countUnreadEl, String(unread));
        }

        function updateFilterView() {
            const rows = getRows();
            const query = dom.searchInput ? dom.searchInput.value.trim().toLowerCase() : '';
            if (dom.clearSearchBtn) {
                dom.clearSearchBtn.hidden = query === '';
            }
            if (rows.length === 0) {
                utils.setHidden(dom.filterEmptyEl, true);
                utils.setHidden(dom.emptyPanelEl, false);
                utils.setHidden(dom.listSectionEl, true);
                return;
            }
            utils.setHidden(dom.emptyPanelEl, true);
            let shown = 0;
            rows.forEach(function (row) {
                const haystack = (row.getAttribute('data-search') || '').toLowerCase();
                const matchesText = query === '' || haystack.indexOf(query) !== -1;
                const matchesFilter = state.activeFilter === 'all' || row.getAttribute('data-unread') === '1';
                const visible = matchesText && matchesFilter;
                row.hidden = !visible;
                if (visible) {
                    shown++;
                }
            });
            utils.setHidden(dom.listSectionEl, shown === 0);
            utils.setHidden(dom.filterEmptyEl, shown > 0);
        }

        function updateUserListVisibility() {
            const count = getRows().length;
            utils.setText(dom.listCountEl, String(count));
            utils.setHidden(dom.listEl, count === 0);
            utils.setHidden(dom.emptyEl, count > 0);
        }

        const renderer = MU.render.createRenderer({
            cfg: cfg,
            dom: dom,
            classes: classes,
            threadState: threadState,
            getState: function () {
                return state;
            },
            afterRowsChange: refreshAfterRowChange,
            openConversation: function (convId, triggerEl) {
                openConversation(convId, triggerEl);
            },
            closeModal: function () {
                closeModal();
            },
            openCompose: function () {
                openCompose();
            }
        });

        const compose = MU.compose && cfg.verify
            ? MU.compose.createComposeController({
                cfg: cfg,
                dom: dom,
                getState: function () {
                    return state;
                },
                setComposeFeedback: renderer.setComposeFeedback
            })
            : null;

        function removeRow(convId) {
            const row = getRow(convId);
            if (row) {
                row.remove();
            }
            refreshAfterRowChange();
        }

        function markRowRead(convId) {
            const row = getRow(convId);
            if (!row) {
                return;
            }
            row.setAttribute('data-unread', '0');
            row.classList.remove(classes.rowUnread);
            const dot = row.querySelector('.' + classes.unreadDot);
            if (dot) {
                dot.remove();
            }
        }

        function refreshList() {
            return api.requestJson(cfg.endpoints.list)
                .then(function (data) {
                    if (!data || !data.ok || !Array.isArray(data.conversations)) {
                        return data;
                    }
                    const json = JSON.stringify(data.conversations);
                    if (json !== state.lastListJson) {
                        state.lastListJson = json;
                        renderer.renderList(data.conversations);
                    } else if (cfg.mode === 'admin') {
                        if (dom.countAllEl && typeof data.total_count === 'number') {
                            dom.countAllEl.textContent = String(data.total_count);
                        }
                        if (dom.countUnreadEl && typeof data.unread_count === 'number') {
                            dom.countUnreadEl.textContent = String(data.unread_count);
                        }
                    }
                    if (typeof data.unread_count === 'number') {
                        syncUnread(data.unread_count);
                    }
                    if (state.currentConversationId && !state.conversationDeleted && dom.overlayEl && !dom.overlayEl.hidden) {
                        const exists = data.conversations.some(function (item) {
                            return parseInt(item.id, 10) === state.currentConversationId;
                        });
                        if (!exists) {
                            showConversationDeleted(state.currentConversationId);
                        }
                    }
                    return data;
                });
        }

        const listPoller = api.createPoller({
            intervalMs: LIST_POLL_MS,
            shouldSkip: function () {
                return document.hidden;
            },
            run: refreshList,
            onTimerChange: function (timer) {
                state.listPollTimer = timer;
            }
        });

        function scheduleListPoll() {
            listPoller.schedule();
        }

        function isThreadPollActive(convId) {
            return !!convId &&
                state.currentConversationId === convId &&
                !state.conversationDeleted &&
                !!dom.overlayEl &&
                !dom.overlayEl.hidden;
        }

        function pollThreadOnce() {
            const convId = threadPollConversationId;
            return api.requestJson(cfg.endpoints.thread(convId))
                .then(function (data) {
                    if (!isThreadPollActive(convId)) {
                        return false;
                    }
                    if (data && data.ok) {
                        const messages = data.messages || [];
                        if (api.maxMessageId(messages) >= state.lastThreadMaxId) {
                            applyMessages(messages);
                        }
                        if (data.conversation) {
                            renderer.applyConversationMeta(data.conversation);
                        }
                        if (typeof data.unread_count === 'number') {
                            syncUnread(data.unread_count);
                        }
                        markRowRead(convId);
                        return true;
                    }
                    if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                        return false;
                    }
                    return true;
                })
                .catch(function () {
                    return state.currentConversationId === convId && !state.conversationDeleted;
                });
        }

        const threadPoller = api.createPoller({
            intervalMs: THREAD_POLL_MS,
            shouldStop: function () {
                return !isThreadPollActive(threadPollConversationId);
            },
            shouldSkip: function () {
                return document.hidden || state.replyBusy;
            },
            run: pollThreadOnce,
            rescheduleOnError: function () {
                return state.currentConversationId === threadPollConversationId && !state.conversationDeleted;
            },
            onTimerChange: function (timer) {
                state.threadPollTimer = timer;
            }
        });

        function scheduleThreadPoll(convId) {
            threadPollConversationId = convId;
            threadPoller.schedule();
        }

        function stopThreadPoll() {
            threadPoller.stop();
        }

        function applyMessages(messages) {
            const sig = api.messagesSignature(messages);
            if (sig === state.lastThreadSignature) {
                return;
            }
            renderer.renderMessages(messages);
            state.lastThreadSignature = sig;
            state.lastThreadMaxId = api.maxMessageId(messages);
        }

        function showConversationDeleted(convId) {
            if (!convId) {
                return;
            }
            if (state.currentConversationId && convId !== state.currentConversationId) {
                removeRow(convId);
                return;
            }
            state.conversationDeleted = true;
            stopThreadPoll();
            state.lastThreadSignature = null;
            state.lastThreadMaxId = 0;
            renderer.setFeedbackText('', '');
            renderer.renderConversationDeleted();
            utils.setDisplay(dom.replyForm, 'none');
            utils.setDisplay(dom.deleteForm, 'none');
            if (cfg.mode === 'user') {
                utils.setDisplay(dom.deleteBtn, 'none');
            }
            utils.setDisabled(dom.replySubmitBtn, true);
            utils.setDisabled(dom.deleteBtn, true);
            removeRow(convId);
        }

        function openModalShell() {
            dom.overlayEl.hidden = false;
            dom.overlayEl.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            stopThreadPoll();
            dom.overlayEl.classList.remove('is-open');
            dom.overlayEl.hidden = true;
            document.body.style.overflow = '';
            state.currentConversationId = 0;
            state.conversationDeleted = false;
            renderer.setFeedbackText('', '');
            if (window.history && window.history.replaceState && window.location.search.indexOf('id=') !== -1) {
                window.history.replaceState({}, '', cfg.pageUrl);
            }
            if (state.lastTriggerEl && typeof state.lastTriggerEl.focus === 'function') {
                state.lastTriggerEl.focus();
            }
        }

        function openConversation(convId, triggerEl) {
            stopThreadPoll();
            state.lastTriggerEl = triggerEl || null;
            state.currentConversationId = convId;
            state.conversationDeleted = false;
            state.lastThreadSignature = null;
            state.lastThreadMaxId = 0;
            renderer.setFeedbackText('', '');
            dom.replyTextarea.value = '';
            dom.replyTextarea.disabled = false;
            utils.setText(dom.charCountEl, '0 / 2000');
            utils.setDisabled(dom.replySubmitBtn, true);
            utils.setDisabled(dom.deleteBtn, true);
            utils.setDisplay(dom.deleteBtn, '');
            utils.setDisplay(dom.replyForm, '');
            utils.setDisplay(dom.deleteForm, '');

            let triggerAvatarUrl = '';
            let triggerAvatarChar = cfg.rowAvatarFallbackChar;
            if (triggerEl) {
                const rowImg = triggerEl.querySelector('.' + classes.avatar + ' img');
                const rowChar = triggerEl.querySelector('.' + classes.avatar + ' > span');
                triggerAvatarUrl = rowImg ? rowImg.getAttribute('src') || '' : '';
                triggerAvatarChar = rowChar ? rowChar.textContent : cfg.rowAvatarFallbackChar;
            }
            dom.modalTitleEl.textContent = cfg.initialModalTitle;
            dom.modalSubEl.textContent = '';
            renderer.renderThreadAvatar(dom.modalAvatarEl, triggerAvatarUrl, triggerAvatarChar);
            openModalShell();
            renderer.renderThreadLoading();

            api.requestJson(cfg.endpoints.thread(convId))
                .then(function (data) {
                    if (state.currentConversationId !== convId) {
                        return;
                    }
                    if (!data || !data.ok) {
                        if (data && data.code === 'deleted') {
                            showConversationDeleted(convId);
                            return;
                        }
                        renderer.renderThreadError(data && data.msg ? data.msg : cfg.loadErrorMessage, convId);
                        return;
                    }
                    const conv = data.conversation;
                    renderer.applyConversationMeta(conv);
                    utils.setDisabled(dom.replySubmitBtn, false);
                    utils.setDisabled(dom.deleteBtn, false);
                    applyMessages(data.messages);
                    markRowRead(conv.id);
                    if (typeof data.unread_count === 'number') {
                        syncUnread(data.unread_count);
                    }
                    if (cfg.mode === 'admin') {
                        updateFilterView();
                    }
                    scheduleThreadPoll(convId);
                })
                .catch(function () {
                    if (state.currentConversationId === convId) {
                        renderer.renderThreadError(cfg.networkErrorMessage, convId);
                    }
                });
        }

        function openCompose() {
            if (compose) {
                compose.openCompose();
            }
        }

        function setReplyBusy(busy) {
            state.replyBusy = busy;
            utils.setDisabled(dom.replySubmitBtn, busy);
        }

        function runVerify(setBusy, retry) {
            if (!compose) {
                return false;
            }
            return compose.runVerify(setBusy, retry);
        }

        function sendReply(payload) {
            setReplyBusy(true);
            const formData = new FormData(dom.replyForm);
            formData.append('ajax', '1');
            if (payload) {
                formData.append('verify_payload', JSON.stringify(payload));
            }
            api.requestJson(cfg.endpoints.post, { method: 'POST', body: formData })
                .then(function (data) {
                    setReplyBusy(false);
                    if (!data || !data.ok) {
                        if (data && data.code === 'verify_required' && cfg.verify) {
                            if (!runVerify(setReplyBusy, sendReply)) {
                                renderer.setFeedbackText('error', '发送过于频繁，请稍后再试。');
                            }
                            return;
                        }
                        if (data && data.code === 'deleted' && state.currentConversationId) {
                            showConversationDeleted(state.currentConversationId);
                            return;
                        }
                        renderer.setFeedbackText('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                        return;
                    }
                    dom.replyTextarea.value = '';
                    utils.setText(dom.charCountEl, '0 / 2000');
                    applyMessages(data.messages);
                    markRowRead(data.conversation_id);
                    if (typeof data.unread_count === 'number') {
                        syncUnread(data.unread_count);
                    }
                    if (cfg.mode === 'admin') {
                        if (data.reply_target_id) {
                            dom.replyIdInput.value = String(data.reply_target_id);
                        }
                        renderer.setFeedbackText('success', data.msg || '回复已发送。');
                        refreshList().catch(function () {});
                        updateFilterView();
                    } else {
                        renderer.setFeedbackText('', '');
                        refreshList().catch(function () {});
                    }
                })
                .catch(function () {
                    setReplyBusy(false);
                    renderer.setFeedbackText('error', '网络异常，发送失败。');
                });
        }

        function deleteConversation(convId, formData) {
            api.requestJson(cfg.endpoints.post, { method: 'POST', body: formData })
                .then(function (data) {
                    utils.setDisabled(dom.deleteBtn, false);
                    if (!data || !data.ok) {
                        if (data && data.code === 'deleted' && state.currentConversationId) {
                            showConversationDeleted(state.currentConversationId);
                            return;
                        }
                        renderer.setFeedbackText('error', data && data.msg ? data.msg : '删除失败，请稍后重试。');
                        return;
                    }
                    removeRow(convId);
                    state.lastTriggerEl = null;
                    closeModal();
                    refreshAfterRowChange();
                    if (typeof data.unread_count === 'number') {
                        syncUnread(data.unread_count);
                    }
                    refreshList().catch(function () {});
                })
                .catch(function () {
                    utils.setDisabled(dom.deleteBtn, false);
                    renderer.setFeedbackText('error', '网络异常，删除失败。');
                });
        }

        function handleDeleteButton() {
            if (!state.currentConversationId || state.conversationDeleted) {
                return;
            }
            if (!window.confirm(cfg.deletePrompt)) {
                return;
            }
            utils.setDisabled(dom.deleteBtn, true);
            const convId = state.currentConversationId;
            deleteConversation(convId, cfg.buildDeleteFormData(convId));
        }

        function handleDeleteSubmit(event) {
            event.preventDefault();
            if (!window.confirm(cfg.deletePrompt)) {
                return;
            }
            utils.setDisabled(dom.deleteBtn, true);
            const convId = parseInt(dom.deleteIdInput.value || '0', 10);
            const formData = new FormData(dom.deleteForm);
            formData.append('ajax', '1');
            deleteConversation(convId, formData);
        }

        function handleReplySubmit(event) {
            event.preventDefault();
            if (state.conversationDeleted || state.replyBusy) {
                return;
            }
            if (!dom.replyTextarea.value.trim()) {
                renderer.setFeedbackText('error', cfg.emptyReplyMessage);
                dom.replyTextarea.focus();
                return;
            }
            renderer.setFeedbackText('', '');
            sendReply(null);
        }

        function initList() {
            if (cfg.mode !== 'admin') {
                return;
            }
            if (dom.searchInput) {
                dom.searchInput.addEventListener('input', updateFilterView);
            }
            if (dom.clearSearchBtn) {
                dom.clearSearchBtn.addEventListener('click', function () {
                    dom.searchInput.value = '';
                    updateFilterView();
                    dom.searchInput.focus();
                });
            }
            (dom.filterButtons || []).forEach(function (btn) {
                btn.addEventListener('click', function () {
                    state.activeFilter = btn.getAttribute('data-filter') || 'all';
                    dom.filterButtons.forEach(function (item) {
                        const selected = item === btn;
                        item.classList.toggle('is-active', selected);
                        item.setAttribute('aria-pressed', selected ? 'true' : 'false');
                    });
                    updateFilterView();
                });
            });
            if (dom.resetFiltersBtn) {
                dom.resetFiltersBtn.addEventListener('click', function () {
                    if (dom.searchInput) {
                        dom.searchInput.value = '';
                    }
                    state.activeFilter = 'all';
                    dom.filterButtons.forEach(function (item) {
                        const selected = item.getAttribute('data-filter') === 'all';
                        item.classList.toggle('is-active', selected);
                        item.setAttribute('aria-pressed', selected ? 'true' : 'false');
                    });
                    updateFilterView();
                });
            }
        }

        function initThread() {
            if (dom.listEl) {
                dom.listEl.addEventListener('click', function (event) {
                    const row = event.target.closest(rowSelector());
                    if (!row) {
                        return;
                    }
                    event.preventDefault();
                    const id = parseInt(row.getAttribute('data-id') || '0', 10);
                    if (id > 0) {
                        openConversation(id, row);
                    }
                });
            }
            if (dom.closeBtn) {
                dom.closeBtn.addEventListener('click', closeModal);
            }
            if (dom.overlayEl) {
                dom.overlayEl.addEventListener('click', function (event) {
                    if (event.target === dom.overlayEl) {
                        closeModal();
                    }
                });
            }
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && dom.overlayEl && !dom.overlayEl.hidden) {
                    closeModal();
                }
            });
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) {
                    refreshList().catch(function () {});
                }
            });
            if (dom.replyTextarea) {
                dom.replyTextarea.addEventListener('input', function () {
                    utils.setText(dom.charCountEl, dom.replyTextarea.value.length + ' / 2000');
                });
                dom.replyTextarea.addEventListener('keydown', function (event) {
                    if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
                        event.preventDefault();
                        if (!dom.replySubmitBtn.disabled) {
                            if (dom.replyForm.requestSubmit) {
                                dom.replyForm.requestSubmit();
                            } else {
                                dom.replyForm.dispatchEvent(new Event('submit', { cancelable: true }));
                            }
                        }
                    }
                });
            }
            if (dom.replyForm) {
                dom.replyForm.addEventListener('submit', handleReplySubmit);
            }
            if (cfg.mode === 'user' && dom.deleteBtn) {
                dom.deleteBtn.addEventListener('click', handleDeleteButton);
            }
            if (dom.deleteForm) {
                dom.deleteForm.addEventListener('submit', handleDeleteSubmit);
            }
        }

        function initCompose() {
            if (compose) {
                compose.initCompose();
            }
        }

        function start() {
            if (cfg.initialOpenId > 0 && dom.listEl) {
                const initialRow = getRow(cfg.initialOpenId);
                if (initialRow) {
                    openConversation(cfg.initialOpenId, initialRow);
                }
            }
            refreshAfterRowChange();
            scheduleListPoll();
        }

        return {
            dom: dom,
            state: state,
            initList: initList,
            initThread: initThread,
            initCompose: initCompose,
            start: start,
            refreshList: refreshList,
            scheduleListPoll: scheduleListPoll,
            renderList: renderer.renderList,
            removeRow: removeRow,
            markRowRead: markRowRead,
            applyMessages: applyMessages,
            showConversationDeleted: showConversationDeleted,
            openConversation: openConversation,
            closeModal: closeModal,
            openCompose: openCompose,
            syncCounts: syncCounts,
            updateFilterView: updateFilterView,
            getRows: getRows,
            setFeedback: renderer.setFeedbackText,
            createAvatarImage: renderer.createAvatar,
            renderAvatar: function (container, avatarUrl, avatarChar) {
                renderer.renderThreadAvatar(container, avatarUrl, avatarChar);
            }
        };
    }

    MU.app = {
        createMessagingApp: createMessagingApp
    };
})(window, document);
