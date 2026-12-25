(function (window, document) {
    'use strict';

    const createEl = window.MessageUtils.createEl;
    const requestJson = window.MessageUtils.requestJson;
    const app = window.KD.adminMessages;
    const dom = app.dom;
    const state = app.state;

    function syncCounts() {
        const rows = app.getRows();
        let unread = 0;
        rows.forEach(function (row) {
            if (row.getAttribute('data-unread') === '1') {
                unread++;
            }
        });
        if (dom.countAllEl) {
            dom.countAllEl.textContent = String(rows.length);
        }
        if (dom.countUnreadEl) {
            dom.countUnreadEl.textContent = String(unread);
        }
    }

    function updateFilterView() {
        const rows = app.getRows();
        const query = dom.searchInput ? dom.searchInput.value.trim().toLowerCase() : '';
        if (dom.clearSearchBtn) {
            dom.clearSearchBtn.hidden = query === '';
        }
        if (rows.length === 0) {
            if (dom.filterEmptyEl) dom.filterEmptyEl.hidden = true;
            if (dom.emptyPanelEl) dom.emptyPanelEl.hidden = false;
            if (dom.listSectionEl) dom.listSectionEl.hidden = true;
            return;
        }
        if (dom.emptyPanelEl) dom.emptyPanelEl.hidden = true;
        let shown = 0;
        rows.forEach(function (row) {
            const haystack = (row.getAttribute('data-search') || '').toLowerCase();
            const matchesText = query === '' || haystack.indexOf(query) !== -1;
            const matchesFilter = state.activeFilter === 'all' || row.getAttribute('data-unread') === '1';
            const visible = matchesText && matchesFilter;
            row.hidden = !visible;
            if (visible) shown++;
        });
        if (dom.listSectionEl) dom.listSectionEl.hidden = shown === 0;
        if (dom.filterEmptyEl) dom.filterEmptyEl.hidden = shown > 0;
    }

    function buildRow(item) {
        const row = createEl('a', 'msg-row' + (item.unread ? ' is-unread' : ''));
        row.href = '?id=' + encodeURIComponent(item.id);
        row.setAttribute('data-id', String(item.id));
        row.setAttribute('data-unread', item.unread ? '1' : '0');
        row.setAttribute('data-search', item.search || '');

        const avatar = createEl('span', 'msg-avatar');
        avatar.setAttribute('aria-hidden', 'true');
        avatar.appendChild(app.createAvatarImage(item.avatar_url));
        avatar.appendChild(createEl('span', '', item.avatar_char || '用'));
        if (item.unread) {
            const dot = createEl('i', 'msg-unread-dot');
            dot.setAttribute('aria-label', '未读');
            avatar.appendChild(dot);
        }
        row.appendChild(avatar);

        const body = createEl('span', 'msg-row-body');
        body.appendChild(createEl('span', 'msg-row-name', item.display_name || '用户'));
        body.appendChild(createEl('span', 'msg-row-preview', item.preview || '（空消息）'));
        const timeEl = createEl('time', 'msg-row-date', item.date || item.full_time || '');
        timeEl.title = item.full_time || item.date || '';
        body.appendChild(timeEl);
        row.appendChild(body);
        return row;
    }

    function renderList(items) {
        if (!dom.listEl) return;
        app.clearNode(dom.listEl);
        (items || []).forEach(function (item) {
            dom.listEl.appendChild(buildRow(item));
        });
        syncCounts();
        updateFilterView();
    }

    function removeRow(convId) {
        if (!dom.listEl) return;
        const row = dom.listEl.querySelector('.msg-row[data-id="' + convId + '"]');
        if (row) {
            row.remove();
        }
    }

    function markRowRead(convId) {
        const row = dom.listEl ? dom.listEl.querySelector('.msg-row[data-id="' + convId + '"]') : null;
        if (!row) return;
        row.setAttribute('data-unread', '0');
        row.classList.remove('is-unread');
        const dot = row.querySelector('.msg-unread-dot');
        if (dot) {
            dot.remove();
        }
    }

    function refreshList() {
        return requestJson('messages.php?ajax=list')
            .then(function (data) {
                if (!data || !data.ok || !Array.isArray(data.conversations)) {
                    return data;
                }
                const json = JSON.stringify(data.conversations);
                if (json !== state.lastListJson) {
                    state.lastListJson = json;
                    renderList(data.conversations);
                } else {
                    if (dom.countAllEl && typeof data.total_count === 'number') {
                        dom.countAllEl.textContent = String(data.total_count);
                    }
                    if (dom.countUnreadEl && typeof data.unread_count === 'number') {
                        dom.countUnreadEl.textContent = String(data.unread_count);
                    }
                }
                if (state.currentConversationId && !state.conversationDeleted && dom.overlayEl && !dom.overlayEl.hidden) {
                    const exists = data.conversations.some(function (item) {
                        return parseInt(item.id, 10) === state.currentConversationId;
                    });
                    if (!exists && app.showConversationDeleted) {
                        app.showConversationDeleted(state.currentConversationId);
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
        }, app.LIST_POLL_MS);
    }

    app.syncCounts = syncCounts;
    app.updateFilterView = updateFilterView;
    app.renderList = renderList;
    app.removeRow = removeRow;
    app.markRowRead = markRowRead;
    app.refreshList = refreshList;
    app.scheduleListPoll = scheduleListPoll;
})(window, document);
