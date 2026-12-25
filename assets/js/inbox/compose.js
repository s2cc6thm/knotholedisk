(function (window, document) {
    'use strict';

    const inbox = window.KD.inbox;
    const requestJson = window.MessageUtils.requestJson;
    const dom = inbox.dom;
    const state = inbox.state;

    function openCompose() {
        if (dom.composeEl) {
            dom.composeEl.open = true;
            if (typeof dom.composeEl.scrollIntoView === 'function') {
                dom.composeEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
        if (dom.composeSubject) {
            dom.composeSubject.focus();
        }
    }

    function openVerify(onFail, setBusy, onSuccess) {
        if (!window.CBVerify || !window.CBVerify.isEnabled()) {
            onFail('发送过于频繁，请稍后再试。');
            return;
        }
        setBusy(true);
        window.CBVerify.open({
            action: 'message',
            title: '消息发送验证',
            description: '发送较为频繁，请完成人机验证后继续发送'
        }).then(function (payload) {
            if (!payload) {
                setBusy(false);
                return;
            }
            onSuccess(payload);
        });
    }

    function setReplyBusy(busy) {
        state.replyBusy = busy;
        dom.replySubmitBtn.disabled = busy;
    }

    function setComposeBusy(busy) {
        state.composeBusy = busy;
        if (dom.composeSubmitBtn) dom.composeSubmitBtn.disabled = busy;
    }

    function sendReply(payload) {
        setReplyBusy(true);
        const formData = new FormData(dom.replyForm);
        formData.append('ajax', '1');
        if (payload) formData.append('verify_payload', JSON.stringify(payload));
        requestJson('inbox.php', { method: 'POST', body: formData })
            .then(function (data) {
                setReplyBusy(false);
                if (!data || !data.ok) {
                    if (data && data.code === 'verify_required') {
                        openVerify(function (msg) { inbox.setFeedback('error', msg); }, setReplyBusy, sendReply);
                        return;
                    }
                    if (data && data.code === 'deleted' && state.currentConversationId) {
                        inbox.showConversationDeleted(state.currentConversationId);
                        return;
                    }
                    inbox.setFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                    return;
                }
                dom.replyTextarea.value = '';
                dom.charCountEl.textContent = '0 / 2000';
                inbox.applyMessages(data.messages);
                inbox.markRowRead(data.conversation_id);
                if (typeof data.unread_count === 'number') inbox.syncUnreadUI(data.unread_count);
                inbox.setFeedback('', '');
                inbox.refreshList().catch(function () {});
            })
            .catch(function () {
                setReplyBusy(false);
                inbox.setFeedback('error', '网络异常，发送失败。');
            });
    }

    function sendCompose(payload) {
        setComposeBusy(true);
        const formData = new FormData(dom.composeForm);
        formData.append('ajax', '1');
        if (payload) formData.append('verify_payload', JSON.stringify(payload));
        requestJson('inbox.php', { method: 'POST', body: formData })
            .then(function (data) {
                if (!data || !data.ok) {
                    setComposeBusy(false);
                    if (data && data.code === 'verify_required') {
                        openVerify(function (msg) { inbox.setComposeFeedback('error', msg); }, setComposeBusy, sendCompose);
                        return;
                    }
                    inbox.setComposeFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                    return;
                }
                window.location.href = 'inbox.php?id=' + encodeURIComponent(data.conversation_id);
            })
            .catch(function () {
                setComposeBusy(false);
                inbox.setComposeFeedback('error', '网络异常，发送失败。');
            });
    }

    function handleDeleteConversation() {
        if (!state.currentConversationId || state.conversationDeleted) return;
        if (!window.confirm('确定删除这条对话？删除后将不再显示在消息列表中。')) return;
        dom.deleteBtn.disabled = true;
        const convId = state.currentConversationId;
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('csrf_token', dom.replyForm.querySelector('input[name="csrf_token"]').value);
        formData.append('id', String(convId));
        formData.append('ajax', '1');

        requestJson('inbox.php', { method: 'POST', body: formData })
            .then(function (data) {
                dom.deleteBtn.disabled = false;
                if (!data || !data.ok) {
                    if (data && data.code === 'deleted' && state.currentConversationId) {
                        inbox.showConversationDeleted(state.currentConversationId);
                        return;
                    }
                    inbox.setFeedback('error', data && data.msg ? data.msg : '删除失败，请稍后重试。');
                    return;
                }
                inbox.removeRow(convId);
                state.lastTriggerEl = null;
                inbox.closeModal();
                if (typeof data.unread_count === 'number') {
                    inbox.syncUnreadUI(data.unread_count);
                }
                inbox.refreshList().catch(function () {});
            })
            .catch(function () {
                dom.deleteBtn.disabled = false;
                inbox.setFeedback('error', '网络异常，删除失败。');
            });
    }

    function bindEvents() {
        if (dom.rowsEl) {
            dom.rowsEl.addEventListener('click', function (e) {
                const row = e.target.closest('.inbox-item');
                if (!row) return;
                e.preventDefault();
                const id = parseInt(row.getAttribute('data-id') || '0', 10);
                if (id > 0) inbox.openConversation(id, row);
            });
        }
        if (dom.closeBtn) {
            dom.closeBtn.addEventListener('click', inbox.closeModal);
        }
        if (dom.overlayEl) {
            dom.overlayEl.addEventListener('click', function (e) {
                if (e.target === dom.overlayEl) inbox.closeModal();
            });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && dom.overlayEl && !dom.overlayEl.hidden) {
                inbox.closeModal();
            }
        });
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) inbox.refreshList().catch(function () {});
        });
        if (dom.replyTextarea) {
            dom.replyTextarea.addEventListener('input', function () {
                dom.charCountEl.textContent = dom.replyTextarea.value.length + ' / 2000';
            });
            dom.replyTextarea.addEventListener('keydown', function (e) {
                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                    e.preventDefault();
                    if (!dom.replySubmitBtn.disabled) {
                        if (dom.replyForm.requestSubmit) dom.replyForm.requestSubmit();
                        else dom.replyForm.dispatchEvent(new Event('submit', { cancelable: true }));
                    }
                }
            });
        }
        if (dom.replyForm) {
            dom.replyForm.addEventListener('submit', function (e) {
                e.preventDefault();
                if (state.conversationDeleted || state.replyBusy) return;
                if (!dom.replyTextarea.value.trim()) {
                    inbox.setFeedback('error', '消息内容不能为空。');
                    dom.replyTextarea.focus();
                    return;
                }
                inbox.setFeedback('', '');
                sendReply(null);
            });
        }
        if (dom.composeForm) {
            dom.composeForm.addEventListener('submit', function (e) {
                e.preventDefault();
                if (state.composeBusy) return;
                const subjectValue = dom.composeSubject ? dom.composeSubject.value.trim() : '';
                const contentValue = dom.composeContent ? dom.composeContent.value.trim() : '';
                inbox.setComposeFeedback('', '');
                if (!subjectValue) {
                    inbox.setComposeFeedback('error', '请填写消息主题。');
                    if (dom.composeSubject) dom.composeSubject.focus();
                    return;
                }
                if (!contentValue) {
                    inbox.setComposeFeedback('error', '消息内容不能为空。');
                    if (dom.composeContent) dom.composeContent.focus();
                    return;
                }
                sendCompose(null);
            });
        }
        if (dom.deleteBtn) {
            dom.deleteBtn.addEventListener('click', handleDeleteConversation);
        }
    }

    inbox.openCompose = openCompose;
    bindEvents();

    if (state.initialOpenId > 0 && dom.rowsEl) {
        const initialRow = dom.rowsEl.querySelector('.inbox-item[data-id="' + state.initialOpenId + '"]');
        if (initialRow) {
            inbox.openConversation(state.initialOpenId, initialRow);
        }
    }
    inbox.updateListVisibility();
    inbox.scheduleListPoll();
})(window, document);
