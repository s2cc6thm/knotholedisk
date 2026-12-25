(function (window, document) {
    'use strict';

    const createEl = window.MessageUtils.createEl;
    const requestJson = window.MessageUtils.requestJson;
    const inbox = window.KD.inbox;
    const dom = inbox.dom;
    const state = inbox.state;

    function buildRow(item) {
        const row = createEl('a', 'inbox-item' + (item.unread ? ' is-unread' : ''));
        row.href = '?id=' + encodeURIComponent(item.id);
        row.setAttribute('data-id', String(item.id));
        row.setAttribute('data-unread', item.unread ? '1' : '0');

        const avatar = createEl('span', 'inbox-avatar');
        avatar.setAttribute('aria-hidden', 'true');
        avatar.appendChild(inbox.createAvatarImage(item.avatar_url));
        avatar.appendChild(createEl('span', '', item.avatar_char || '管'));
        if (item.unread) {
            const dot = createEl('i', 'inbox-unread-dot');
            dot.setAttribute('aria-label', '未读');
            avatar.appendChild(dot);
        }
        row.appendChild(avatar);

        const body = createEl('span', 'inbox-item-body');
        const top = createEl('span', 'inbox-item-top');
        top.appendChild(createEl('span', 'inbox-item-title', item.title || '消息'));
        const timeEl = createEl('time', 'inbox-item-time', item.date || item.full_time || '');
        timeEl.title = item.full_time || item.date || '';
        top.appendChild(timeEl);
        body.appendChild(top);
        body.appendChild(createEl('span', 'inbox-item-preview', item.preview || '（空消息）'));
        row.appendChild(body);
        return row;
    }

    function updateListVisibility() {
        const count = dom.rowsEl ? dom.rowsEl.querySelectorAll('.inbox-item').length : 0;
        if (dom.listCountEl) {
            dom.listCountEl.textContent = String(count);
        }
        if (dom.rowsEl) {
            dom.rowsEl.hidden = count === 0;
        }
        if (dom.emptyEl) {
            dom.emptyEl.hidden = count > 0;
        }
    }

    function renderList(items) {
        if (!dom.rowsEl) return;
        inbox.clearNode(dom.rowsEl);
        (items || []).forEach(function (item) {
            dom.rowsEl.appendChild(buildRow(item));
        });
        updateListVisibility();
    }

    function removeRow(convId) {
        if (!dom.rowsEl) return;
        const row = dom.rowsEl.querySelector('.inbox-item[data-id="' + convId + '"]');
        if (row) {
            row.remove();
        }
        updateListVisibility();
    }

    function markRowRead(convId) {
        if (!dom.rowsEl) return;
        const row = dom.rowsEl.querySelector('.inbox-item[data-id="' + convId + '"]');
        if (!row) return;
        row.setAttribute('data-unread', '0');
        row.classList.remove('is-unread');
        const dot = row.querySelector('.inbox-unread-dot');
        if (dot) {
            dot.remove();
        }
    }

    function refreshList() {
        return requestJson('inbox.php?ajax=list')
            .then(function (data) {
                if (!data || !data.ok || !Array.isArray(data.conversations)) {
                    return data;
                }
                const json = JSON.stringify(data.conversations);
                if (json !== state.lastListJson) {
                    state.lastListJson = json;
                    renderList(data.conversations);
                }
                if (typeof data.unread_count === 'number') {
                    inbox.syncUnreadUI(data.unread_count);
                }
                if (state.currentConversationId && !state.conversationDeleted && dom.overlayEl && !dom.overlayEl.hidden) {
                    const exists = data.conversations.some(function (item) {
                        return parseInt(item.id, 10) === state.currentConversationId;
                    });
                    if (!exists && inbox.showConversationDeleted) {
                        inbox.showConversationDeleted(state.currentConversationId);
                    }
                }
                return data;
            });
    }

    function scheduleListPoll() {
        if (state.listPollTimer) {
            clearTimeout(state.listPollTimer);
        }
        state.listPollTimer = setTimeout(function () {
            if (document.hidden) {
                scheduleListPoll();
                return;
            }
            refreshList()
                .then(scheduleListPoll)
                .catch(scheduleListPoll);
        }, inbox.LIST_POLL_MS);
    }

    inbox.buildRow = buildRow;
    inbox.updateListVisibility = updateListVisibility;
    inbox.renderList = renderList;
    inbox.removeRow = removeRow;
    inbox.markRowRead = markRowRead;
    inbox.refreshList = refreshList;
    inbox.scheduleListPoll = scheduleListPoll;
})(window, document);
