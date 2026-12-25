(function (window, document) {
    'use strict';

    const createEl = window.MessageUtils.createEl;
    const requestJson = window.MessageUtils.requestJson;
    const messagesSignature = window.MessageUtils.messagesSignature;
    const maxMessageId = window.MessageUtils.maxMessageId;
    const app = window.KD.adminMessages;
    const dom = app.dom;
    const state = app.state;

    function renderThreadLoading() {
        app.clearNode(dom.threadEl);
        const box = createEl('div', 'msg-thread-state');
        box.appendChild(createEl('i', 'fa fa-spinner fa-spin fa-2x'));
        const text = createEl('p', '', '正在加载对话记录...');
        text.style.marginTop = '12px';
        box.appendChild(text);
        dom.threadEl.appendChild(box);
    }

    function buildStateBox(iconClass, titleText, descText, btnLabel, btnClass, onClick) {
        app.clearNode(dom.threadEl);
        const box = createEl('div', 'msg-thread-state');
        const iconWrap = createEl('div', 'empty-state-icon is-danger');
        iconWrap.style.margin = '0 auto 12px';
        iconWrap.appendChild(createEl('i', iconClass));
        const title = createEl('h3', '', titleText);
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        const desc = createEl('p', '', descText);
        desc.style.margin = '0';
        const btn = createEl('button', btnClass, btnLabel);
        btn.type = 'button';
        btn.addEventListener('click', onClick);
        box.appendChild(iconWrap);
        box.appendChild(title);
        box.appendChild(desc);
        box.appendChild(btn);
        dom.threadEl.appendChild(box);
    }

    function renderThreadError(message, convId) {
        buildStateBox('fa fa-exclamation-circle', '加载会话失败', message || '请检查网络后重试', '重新加载', 'btn btn-default', function () {
            openConversation(convId, state.lastTriggerEl);
        });
    }

    function renderConversationDeleted() {
        buildStateBox('fa fa-trash-o', '该对话已删除', '用户已删除该对话，无法继续回复。请关闭窗口，等待用户重新发起对话。', '关闭窗口', 'btn btn-default', closeModal);
    }

    function stopThreadPoll() {
        if (state.threadPollTimer) {
            clearTimeout(state.threadPollTimer);
            state.threadPollTimer = null;
        }
    }

    function showConversationDeleted(convId) {
        if (!convId) return;
        if (state.currentConversationId && convId !== state.currentConversationId) {
            app.removeRow(convId);
            app.syncCounts();
            app.updateFilterView();
            return;
        }
        state.conversationDeleted = true;
        stopThreadPoll();
        state.lastThreadSignature = null;
        state.lastThreadMaxId = 0;
        app.setFeedback('', '');
        renderConversationDeleted();
        if (dom.replyForm) dom.replyForm.style.display = 'none';
        if (dom.deleteForm) dom.deleteForm.style.display = 'none';
        dom.replySubmitBtn.disabled = true;
        dom.deleteBtn.disabled = true;
        app.removeRow(convId);
        app.syncCounts();
        app.updateFilterView();
    }

    function renderMessages(messages) {
        app.clearNode(dom.threadEl);
        if (!messages || messages.length === 0) {
            const emptyBox = createEl('div', 'msg-thread-state');
            const emptyIcon = createEl('i', 'fa fa-comments-o');
            emptyIcon.setAttribute('aria-hidden', 'true');
            emptyBox.appendChild(emptyIcon);
            emptyBox.appendChild(createEl('p', '', '暂无对话记录'));
            dom.threadEl.appendChild(emptyBox);
            return;
        }
        messages.forEach(function (item) {
            const role = item.role === 'admin' ? 'admin' : (item.role === 'system' ? 'system' : 'user');
            const row = createEl('div', 'msg-bubble-row is-' + role);
            if (role !== 'system') {
                const avatar = createEl('span', 'msg-bubble-avatar is-' + role);
                avatar.setAttribute('aria-hidden', 'true');
                app.renderAvatar(avatar, item.avatar_url, item.avatar_char || (role === 'user' ? '用' : '管'));
                row.appendChild(avatar);
            }
            const bubble = createEl('article', 'msg-bubble is-' + role);
            bubble.appendChild(createEl('div', 'msg-bubble-text', item.content));
            const timeEl = createEl('time', 'msg-bubble-time', item.date || item.time || '');
            if (item.time) timeEl.title = item.time;
            bubble.appendChild(timeEl);
            row.appendChild(bubble);
            dom.threadEl.appendChild(row);
        });
        dom.threadEl.scrollTop = dom.threadEl.scrollHeight;
    }

    function applyMessages(messages) {
        const sig = messagesSignature(messages);
        if (sig === state.lastThreadSignature) return;
        renderMessages(messages);
        state.lastThreadSignature = sig;
        state.lastThreadMaxId = maxMessageId(messages);
    }

    function scheduleThreadPoll(convId) {
        stopThreadPoll();
        state.threadPollTimer = setTimeout(function () {
            if (state.currentConversationId !== convId || !dom.overlayEl || dom.overlayEl.hidden || state.conversationDeleted) {
                return;
            }
            if (document.hidden || state.replyBusy) {
                scheduleThreadPoll(convId);
                return;
            }
            requestJson('messages.php?ajax=thread&id=' + encodeURIComponent(convId))
                .then(function (data) {
                    if (state.currentConversationId !== convId || !dom.overlayEl || dom.overlayEl.hidden || state.conversationDeleted) {
                        return;
                    }
                    if (data && data.ok) {
                        const messages = data.messages || [];
                        if (maxMessageId(messages) >= state.lastThreadMaxId) {
                            applyMessages(messages);
                        }
                        if (data.conversation) {
                            if (dom.modalNameEl) dom.modalNameEl.textContent = '对话详情';
                            if (dom.modalSubEl) dom.modalSubEl.textContent = '';
                            app.renderAvatar(dom.modalAvatarEl, data.conversation.avatar_url, data.conversation.avatar_char);
                            if (data.conversation.reply_target_id) {
                                dom.replyIdInput.value = String(data.conversation.reply_target_id);
                            }
                        }
                        if (typeof data.unread_count === 'number' && dom.countUnreadEl) {
                            dom.countUnreadEl.textContent = String(data.unread_count);
                        }
                        app.markRowRead(convId);
                        scheduleThreadPoll(convId);
                    } else if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                    } else {
                        scheduleThreadPoll(convId);
                    }
                })
                .catch(function () {
                    if (state.currentConversationId === convId && !state.conversationDeleted) {
                        scheduleThreadPoll(convId);
                    }
                });
        }, app.THREAD_POLL_MS);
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
        app.setFeedback('', '');
        if (window.history && window.history.replaceState && window.location.search.indexOf('id=') !== -1) {
            window.history.replaceState({}, '', 'messages.php');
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
        app.setFeedback('', '');
        dom.replyTextarea.value = '';
        dom.charCountEl.textContent = '0 / 2000';
        dom.replySubmitBtn.disabled = true;
        dom.deleteBtn.disabled = true;
        dom.replyTextarea.disabled = false;
        if (dom.replyForm) dom.replyForm.style.display = '';
        if (dom.deleteForm) dom.deleteForm.style.display = '';

        let triggerAvatarUrl = '';
        let triggerAvatarChar = '用';
        if (triggerEl) {
            const rowImg = triggerEl.querySelector('.msg-avatar img');
            const rowChar = triggerEl.querySelector('.msg-avatar > span');
            triggerAvatarUrl = rowImg ? rowImg.getAttribute('src') || '' : '';
            triggerAvatarChar = rowChar ? rowChar.textContent : '用';
        }
        dom.modalNameEl.textContent = '对话详情';
        dom.modalSubEl.textContent = '';
        app.renderAvatar(dom.modalAvatarEl, triggerAvatarUrl, triggerAvatarChar);
        openModalShell();
        renderThreadLoading();

        requestJson('messages.php?ajax=thread&id=' + encodeURIComponent(convId))
            .then(function (data) {
                if (state.currentConversationId !== convId) return;
                if (!data || !data.ok) {
                    if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                        return;
                    }
                    renderThreadError(data && data.msg ? data.msg : '会话加载失败', convId);
                    return;
                }
                const conv = data.conversation;
                dom.modalNameEl.textContent = '对话详情';
                dom.modalSubEl.textContent = '';
                app.renderAvatar(dom.modalAvatarEl, conv.avatar_url, conv.avatar_char);
                dom.replyIdInput.value = String(conv.reply_target_id || conv.id);
                dom.deleteIdInput.value = String(conv.id);
                dom.replySubmitBtn.disabled = false;
                dom.deleteBtn.disabled = false;
                applyMessages(data.messages);
                app.markRowRead(conv.id);
                if (dom.countUnreadEl && typeof data.unread_count === 'number') {
                    dom.countUnreadEl.textContent = String(data.unread_count);
                }
                app.updateFilterView();
                scheduleThreadPoll(convId);
            })
            .catch(function () {
                if (state.currentConversationId === convId) {
                    renderThreadError('网络异常，未能读取会话内容', convId);
                }
            });
    }

    app.showConversationDeleted = showConversationDeleted;
    app.applyMessages = applyMessages;
    app.closeModal = closeModal;
    app.openConversation = openConversation;
})(window, document);
