(function (window, document) {
    'use strict';

    const createEl = window.MessageUtils.createEl;
    const requestJson = window.MessageUtils.requestJson;
    const messagesSignature = window.MessageUtils.messagesSignature;
    const maxMessageId = window.MessageUtils.maxMessageId;
    const inbox = window.KD.inbox;
    const dom = inbox.dom;
    const state = inbox.state;

    function renderThreadLoading() {
        inbox.clearNode(dom.threadEl);
        const box = createEl('div', 'inbox-thread-state');
        box.appendChild(createEl('i', 'fa fa-spinner fa-spin fa-2x'));
        box.appendChild(createEl('p', '', '正在加载聊天记录...'));
        dom.threadEl.appendChild(box);
    }

    function renderThreadError(message, convId) {
        inbox.clearNode(dom.threadEl);
        const box = createEl('div', 'inbox-thread-state');
        box.appendChild(createEl('i', 'fa fa-exclamation-circle'));
        box.appendChild(createEl('p', '', message || '请检查网络后重试'));
        const retryBtn = createEl('button', 'ol-btn ol-btn--secondary', '重新加载');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', function () {
            openConversation(convId, state.lastTriggerEl);
        });
        box.appendChild(retryBtn);
        dom.threadEl.appendChild(box);
    }

    function renderConversationDeleted() {
        inbox.clearNode(dom.threadEl);
        const box = createEl('div', 'inbox-thread-state');
        box.appendChild(createEl('i', 'fa fa-trash-o'));
        const title = createEl('h3', '', '该对话已被删除');
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        box.appendChild(title);
        box.appendChild(createEl('p', '', '管理员已删除该对话，请关闭窗口后重新发起对话。'));
        const reinitBtn = createEl('button', 'ol-btn ol-btn--primary', '重新发起对话');
        reinitBtn.type = 'button';
        reinitBtn.addEventListener('click', function () {
            closeModal();
            if (inbox.openCompose) {
                inbox.openCompose();
            }
        });
        box.appendChild(reinitBtn);
        dom.threadEl.appendChild(box);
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
            inbox.removeRow(convId);
            return;
        }
        state.conversationDeleted = true;
        stopThreadPoll();
        state.lastThreadSignature = null;
        state.lastThreadMaxId = 0;
        inbox.setFeedback('', '');
        renderConversationDeleted();
        if (dom.replyForm) {
            dom.replyForm.style.display = 'none';
        }
        dom.replySubmitBtn.disabled = true;
        dom.deleteBtn.disabled = true;
        dom.deleteBtn.style.display = 'none';
        inbox.removeRow(convId);
    }

    function renderMessages(messages) {
        inbox.clearNode(dom.threadEl);
        if (!messages || messages.length === 0) {
            const emptyBox = createEl('div', 'inbox-thread-state');
            emptyBox.appendChild(createEl('i', 'fa fa-comments-o'));
            emptyBox.appendChild(createEl('p', '', '暂无消息'));
            dom.threadEl.appendChild(emptyBox);
            return;
        }
        messages.forEach(function (item) {
            const role = item.role === 'admin' ? 'admin' : (item.role === 'system' ? 'system' : 'user');
            const row = createEl('div', 'inbox-bubble-row is-' + role);
            if (role !== 'system') {
                const avatar = createEl('span', 'inbox-bubble-avatar is-' + role);
                avatar.setAttribute('aria-hidden', 'true');
                inbox.renderAvatar(avatar, item.avatar_url, item.avatar_char || (role === 'admin' ? '管' : '我'));
                row.appendChild(avatar);
            }
            const bubble = createEl('article', 'inbox-bubble is-' + role);
            bubble.appendChild(createEl('div', 'inbox-bubble-text', item.content));
            const timeEl = createEl('time', 'inbox-bubble-time', item.date || item.time || '');
            if (item.time) {
                timeEl.title = item.time;
            }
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
            requestJson('inbox.php?ajax=thread&id=' + encodeURIComponent(convId))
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
                            dom.modalTitleEl.textContent = data.conversation.title || '消息';
                            dom.modalSubEl.textContent = data.conversation.subtitle || '';
                            inbox.renderAvatar(dom.modalAvatarEl, data.conversation.avatar_url, data.conversation.avatar_char || '管');
                        }
                        if (typeof data.unread_count === 'number') {
                            inbox.syncUnreadUI(data.unread_count);
                        }
                        inbox.markRowRead(convId);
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
        }, inbox.THREAD_POLL_MS);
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
        inbox.setFeedback('', '');
        if (window.history && window.history.replaceState && window.location.search.indexOf('id=') !== -1) {
            window.history.replaceState({}, '', 'inbox.php');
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
        inbox.setFeedback('', '');
        dom.replyTextarea.value = '';
        dom.replyTextarea.disabled = false;
        dom.charCountEl.textContent = '0 / 2000';
        dom.replySubmitBtn.disabled = true;
        dom.deleteBtn.disabled = true;
        dom.deleteBtn.style.display = '';
        if (dom.replyForm) {
            dom.replyForm.style.display = '';
        }

        let triggerAvatarUrl = '';
        let triggerAvatarChar = '管';
        if (triggerEl) {
            const rowImg = triggerEl.querySelector('.inbox-avatar img');
            const rowChar = triggerEl.querySelector('.inbox-avatar > span');
            triggerAvatarUrl = rowImg ? rowImg.getAttribute('src') || '' : '';
            triggerAvatarChar = rowChar ? rowChar.textContent : '管';
        }
        dom.modalTitleEl.textContent = '消息';
        dom.modalSubEl.textContent = '';
        inbox.renderAvatar(dom.modalAvatarEl, triggerAvatarUrl, triggerAvatarChar);
        openModalShell();
        renderThreadLoading();

        requestJson('inbox.php?ajax=thread&id=' + encodeURIComponent(convId))
            .then(function (data) {
                if (state.currentConversationId !== convId) return;
                if (!data || !data.ok) {
                    if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                        return;
                    }
                    renderThreadError(data && data.msg ? data.msg : '加载失败', convId);
                    return;
                }
                const conv = data.conversation;
                dom.modalTitleEl.textContent = conv.title || '消息';
                dom.modalSubEl.textContent = conv.subtitle || '';
                inbox.renderAvatar(dom.modalAvatarEl, conv.avatar_url, conv.avatar_char || '管');
                dom.replyIdInput.value = String(conv.id);
                dom.replySubmitBtn.disabled = false;
                dom.deleteBtn.disabled = false;
                applyMessages(data.messages);
                inbox.markRowRead(conv.id);
                if (typeof data.unread_count === 'number') {
                    inbox.syncUnreadUI(data.unread_count);
                }
                scheduleThreadPoll(convId);
            })
            .catch(function () {
                if (state.currentConversationId === convId) {
                    renderThreadError('网络异常，未能读取聊天记录', convId);
                }
            });
    }

    inbox.showConversationDeleted = showConversationDeleted;
    inbox.applyMessages = applyMessages;
    inbox.closeModal = closeModal;
    inbox.openConversation = openConversation;
})(window, document);
