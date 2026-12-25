(function (window, document) {
    'use strict';

    const app = window.KD.adminMessages;
    const requestJson = window.MessageUtils.requestJson;
    const dom = app.dom;
    const state = app.state;

    function bindFilterEvents() {
        if (dom.searchInput) {
            dom.searchInput.addEventListener('input', app.updateFilterView);
        }
        if (dom.clearSearchBtn) {
            dom.clearSearchBtn.addEventListener('click', function () {
                dom.searchInput.value = '';
                app.updateFilterView();
                dom.searchInput.focus();
            });
        }
        dom.filterButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.activeFilter = btn.getAttribute('data-filter') || 'all';
                dom.filterButtons.forEach(function (item) {
                    const selected = item === btn;
                    item.classList.toggle('is-active', selected);
                    item.setAttribute('aria-pressed', selected ? 'true' : 'false');
                });
                app.updateFilterView();
            });
        });
        if (dom.resetFiltersBtn) {
            dom.resetFiltersBtn.addEventListener('click', function () {
                if (dom.searchInput) dom.searchInput.value = '';
                state.activeFilter = 'all';
                dom.filterButtons.forEach(function (item) {
                    const selected = item.getAttribute('data-filter') === 'all';
                    item.classList.toggle('is-active', selected);
                    item.setAttribute('aria-pressed', selected ? 'true' : 'false');
                });
                app.updateFilterView();
            });
        }
    }

    function handleReplySubmit(e) {
        e.preventDefault();
        if (state.conversationDeleted) return;
        const text = dom.replyTextarea.value.trim();
        if (!text) {
            app.setFeedback('error', '回复内容不能为空。');
            dom.replyTextarea.focus();
            return;
        }
        app.setFeedback('', '');
        state.replyBusy = true;
        dom.replySubmitBtn.disabled = true;
        const formData = new FormData(dom.replyForm);
        formData.append('ajax', '1');

        requestJson('messages.php', { method: 'POST', body: formData })
            .then(function (data) {
                state.replyBusy = false;
                dom.replySubmitBtn.disabled = false;
                if (!data || !data.ok) {
                    if (data && data.code === 'deleted' && state.currentConversationId) {
                        app.showConversationDeleted(state.currentConversationId);
                        return;
                    }
                    app.setFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                    return;
                }
                dom.replyTextarea.value = '';
                dom.charCountEl.textContent = '0 / 2000';
                app.setFeedback('success', data.msg || '回复已发送。');
                if (data.reply_target_id) {
                    dom.replyIdInput.value = String(data.reply_target_id);
                }
                app.applyMessages(data.messages);
                app.markRowRead(data.conversation_id);
                if (typeof data.unread_count === 'number' && dom.countUnreadEl) {
                    dom.countUnreadEl.textContent = String(data.unread_count);
                }
                app.refreshList().catch(function () {});
                app.updateFilterView();
            })
            .catch(function () {
                state.replyBusy = false;
                dom.replySubmitBtn.disabled = false;
                app.setFeedback('error', '网络异常，发送失败。');
            });
    }

    function handleDeleteSubmit(e) {
        e.preventDefault();
        if (!window.confirm('确定删除这个会话？删除后将从消息列表移除。')) return;
        dom.deleteBtn.disabled = true;
        const convId = parseInt(dom.deleteIdInput.value || '0', 10);
        const formData = new FormData(dom.deleteForm);
        formData.append('ajax', '1');

        requestJson('messages.php', { method: 'POST', body: formData })
            .then(function (data) {
                dom.deleteBtn.disabled = false;
                if (!data || !data.ok) {
                    if (data && data.code === 'deleted' && state.currentConversationId) {
                        app.showConversationDeleted(state.currentConversationId);
                        return;
                    }
                    app.setFeedback('error', data && data.msg ? data.msg : '删除失败，请稍后重试。');
                    return;
                }
                app.removeRow(convId);
                state.lastTriggerEl = null;
                app.closeModal();
                app.syncCounts();
                app.updateFilterView();
                app.refreshList().catch(function () {});
            })
            .catch(function () {
                dom.deleteBtn.disabled = false;
                app.setFeedback('error', '网络异常，删除失败。');
            });
    }

    function bindModalAndFormEvents() {
        if (dom.listEl) {
            dom.listEl.addEventListener('click', function (e) {
                const row = e.target.closest('.msg-row');
                if (!row) return;
                e.preventDefault();
                const id = parseInt(row.getAttribute('data-id') || '0', 10);
                if (id > 0) app.openConversation(id, row);
            });
        }
        if (dom.closeBtn) {
            dom.closeBtn.addEventListener('click', app.closeModal);
        }
        if (dom.overlayEl) {
            dom.overlayEl.addEventListener('click', function (e) {
                if (e.target === dom.overlayEl) app.closeModal();
            });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && dom.overlayEl && !dom.overlayEl.hidden) {
                app.closeModal();
            }
        });
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) app.refreshList().catch(function () {});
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
            dom.replyForm.addEventListener('submit', handleReplySubmit);
        }
        if (dom.deleteForm) {
            dom.deleteForm.addEventListener('submit', handleDeleteSubmit);
        }
    }

    bindFilterEvents();
    bindModalAndFormEvents();

    if (state.initialOpenId > 0 && dom.listEl) {
        const initialRow = dom.listEl.querySelector('.msg-row[data-id="' + state.initialOpenId + '"]');
        if (initialRow) {
            app.openConversation(state.initialOpenId, initialRow);
        }
    }
    app.scheduleListPoll();
})(window, document);
