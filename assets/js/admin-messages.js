(function () {
    var createEl = window.MessageUtils.createEl;
    var messagesSignature = window.MessageUtils.messagesSignature;
    var maxMessageId = window.MessageUtils.maxMessageId;

    var initialOpenId = window.ADMIN_MESSAGES.initialOpenId;
    var initialList = window.ADMIN_MESSAGES.initialList;
    var searchInput = document.getElementById('msg-search');
    var clearSearchBtn = document.getElementById('msg-search-clear');
    var filterButtons = Array.prototype.slice.call(document.querySelectorAll('.msg-filter-btn'));
    var listSectionEl = document.getElementById('msg-list-section');
    var listEl = document.getElementById('msg-list');
    var emptyPanelEl = document.getElementById('msg-empty-panel');
    var filterEmptyEl = document.getElementById('msg-filter-empty');
    var resetFiltersBtn = document.getElementById('msg-reset-filters');
    var countAllEl = document.getElementById('msg-count-all');
    var countUnreadEl = document.getElementById('msg-count-unread');

    var overlayEl = document.getElementById('msg-modal-overlay');
    var closeBtn = document.getElementById('msg-modal-close');
    var modalAvatarEl = document.getElementById('msg-modal-avatar');
    var modalNameEl = document.getElementById('msg-modal-name');
    var modalSubEl = document.getElementById('msg-modal-sub');
    var threadEl = document.getElementById('msg-modal-thread');
    var feedbackEl = document.getElementById('msg-modal-feedback');
    var replyForm = document.getElementById('msg-reply-form');
    var replyIdInput = document.getElementById('msg-reply-id');
    var replyTextarea = document.getElementById('msg-reply-content');
    var replySubmitBtn = document.getElementById('msg-reply-submit');
    var charCountEl = document.getElementById('msg-char-count');
    var deleteForm = document.getElementById('msg-delete-form');
    var deleteIdInput = document.getElementById('msg-delete-id');
    var deleteBtn = document.getElementById('msg-delete-btn');

    var activeFilter = 'all';
    var currentConversationId = 0;
    var lastTriggerEl = null;
    var lastListJson = JSON.stringify(initialList || []);
    var lastThreadSignature = null;
    var lastThreadMaxId = 0;
    var conversationDeleted = false;
    var replyBusy = false;
    var threadPollTimer = null;
    var listPollTimer = null;
    var THREAD_POLL_MS = 4000;
    var LIST_POLL_MS = 5000;

    function getRows() {
        return listEl ? Array.prototype.slice.call(listEl.querySelectorAll('.msg-row')) : [];
    }

    function syncCounts() {
        var rows = getRows();
        var unread = 0;
        rows.forEach(function (row) {
            if (row.getAttribute('data-unread') === '1') {
                unread++;
            }
        });
        if (countAllEl) {
            countAllEl.textContent = String(rows.length);
        }
        if (countUnreadEl) {
            countUnreadEl.textContent = String(unread);
        }
    }

    function updateFilterView() {
        var rows = getRows();
        var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        if (clearSearchBtn) {
            clearSearchBtn.hidden = query === '';
        }
        if (rows.length === 0) {
            if (filterEmptyEl) {
                filterEmptyEl.hidden = true;
            }
            if (emptyPanelEl) {
                emptyPanelEl.hidden = false;
            }
            if (listSectionEl) {
                listSectionEl.hidden = true;
            }
            return;
        }
        if (emptyPanelEl) {
            emptyPanelEl.hidden = true;
        }
        var shown = 0;
        rows.forEach(function (row) {
            var haystack = (row.getAttribute('data-search') || '').toLowerCase();
            var matchesText = query === '' || haystack.indexOf(query) !== -1;
            var matchesFilter = activeFilter === 'all' || row.getAttribute('data-unread') === '1';
            var visible = matchesText && matchesFilter;
            row.hidden = !visible;
            if (visible) {
                shown++;
            }
        });
        if (listSectionEl) {
            listSectionEl.hidden = shown === 0;
        }
        if (filterEmptyEl) {
            filterEmptyEl.hidden = shown > 0;
        }
    }

    function setFeedback(type, text) {
        if (!feedbackEl) {
            return;
        }
        if (!text) {
            feedbackEl.hidden = true;
            feedbackEl.textContent = '';
            feedbackEl.className = 'msg-modal-feedback';
            return;
        }
        feedbackEl.className = 'msg-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        feedbackEl.textContent = text;
        feedbackEl.hidden = false;
    }

    function renderAvatar(container, avatarUrl, avatarChar) {
        while (container.firstChild) {
            container.removeChild(container.firstChild);
        }
        var img = document.createElement('img');
        img.alt = '';
        img.src = avatarUrl || '../assets/img/avatar.png';
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = '../assets/img/avatar.png';
                return;
            }
            img.remove();
        };
        container.appendChild(img);
        container.appendChild(createEl('span', '', avatarChar || '用'));
    }

    function buildRow(item) {
        var row = createEl('a', 'msg-row' + (item.unread ? ' is-unread' : ''));
        row.href = '?id=' + encodeURIComponent(item.id);
        row.setAttribute('data-id', String(item.id));
        row.setAttribute('data-unread', item.unread ? '1' : '0');
        row.setAttribute('data-search', item.search || '');
        var avatar = createEl('span', 'msg-avatar');
        avatar.setAttribute('aria-hidden', 'true');
        var img = document.createElement('img');
        img.alt = '';
        img.src = item.avatar_url || '../assets/img/avatar.png';
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = '../assets/img/avatar.png';
                return;
            }
            img.remove();
        };
        avatar.appendChild(img);
        avatar.appendChild(createEl('span', '', item.avatar_char || '用'));
        if (item.unread) {
            var dot = createEl('i', 'msg-unread-dot');
            dot.setAttribute('aria-label', '未读');
            avatar.appendChild(dot);
        }
        row.appendChild(avatar);
        var body = createEl('span', 'msg-row-body');
        body.appendChild(createEl('span', 'msg-row-name', item.display_name || '用户'));
        body.appendChild(createEl('span', 'msg-row-preview', item.preview || '（空消息）'));
        var timeEl = createEl('time', 'msg-row-date', item.date || item.full_time || '');
        timeEl.title = item.full_time || item.date || '';
        body.appendChild(timeEl);
        row.appendChild(body);
        return row;
    }

    function renderList(items) {
        if (!listEl) {
            return;
        }
        while (listEl.firstChild) {
            listEl.removeChild(listEl.firstChild);
        }
        (items || []).forEach(function (item) {
            listEl.appendChild(buildRow(item));
        });
        syncCounts();
        updateFilterView();
    }

    function removeRow(convId) {
        if (!listEl) {
            return;
        }
        var row = listEl.querySelector('.msg-row[data-id="' + convId + '"]');
        if (row) {
            row.remove();
        }
    }

    function refreshList() {
        return fetch('messages.php?ajax=list', {
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok || !Array.isArray(data.conversations)) {
                    return data;
                }
                var json = JSON.stringify(data.conversations);
                if (json !== lastListJson) {
                    lastListJson = json;
                    renderList(data.conversations);
                } else {
                    if (countAllEl && typeof data.total_count === 'number') {
                        countAllEl.textContent = String(data.total_count);
                    }
                    if (countUnreadEl && typeof data.unread_count === 'number') {
                        countUnreadEl.textContent = String(data.unread_count);
                    }
                }
                if (currentConversationId && !conversationDeleted && overlayEl && !overlayEl.hidden) {
                    var exists = data.conversations.some(function (item) {
                        return parseInt(item.id, 10) === currentConversationId;
                    });
                    if (!exists) {
                        showConversationDeleted(currentConversationId);
                    }
                }
                return data;
            });
    }

    function scheduleListPoll() {
        if (listPollTimer) {
            clearTimeout(listPollTimer);
        }
        listPollTimer = setTimeout(function () {
            if (document.hidden) {
                scheduleListPoll();
                return;
            }
            refreshList()
                .then(function () {
                    scheduleListPoll();
                })
                .catch(function () {
                    scheduleListPoll();
                });
        }, LIST_POLL_MS);
    }

    function renderThreadLoading() {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        var box = createEl('div', 'msg-thread-state');
        var icon = createEl('i', 'fa fa-spinner fa-spin fa-2x');
        var text = createEl('p', '', '正在加载对话记录...');
        text.style.marginTop = '12px';
        box.appendChild(icon);
        box.appendChild(text);
        threadEl.appendChild(box);
    }

    function renderThreadError(message, convId) {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        var box = createEl('div', 'msg-thread-state');
        var iconWrap = createEl('div', 'empty-state-icon is-danger');
        iconWrap.style.margin = '0 auto 12px';
        iconWrap.appendChild(createEl('i', 'fa fa-exclamation-circle'));
        var title = createEl('h3', '', '加载会话失败');
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        var desc = createEl('p', '', message || '请检查网络后重试');
        desc.style.margin = '0';
        var retryBtn = createEl('button', 'btn btn-default', '重新加载');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', function () {
            openConversation(convId, lastTriggerEl);
        });
        box.appendChild(iconWrap);
        box.appendChild(title);
        box.appendChild(desc);
        box.appendChild(retryBtn);
        threadEl.appendChild(box);
    }

    function renderConversationDeleted() {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        var box = createEl('div', 'msg-thread-state');
        var iconWrap = createEl('div', 'empty-state-icon is-danger');
        iconWrap.style.margin = '0 auto 12px';
        iconWrap.appendChild(createEl('i', 'fa fa-trash-o'));
        var title = createEl('h3', '', '该对话已删除');
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        var desc = createEl('p', '', '用户已删除该对话，无法继续回复。请关闭窗口，等待用户重新发起对话。');
        desc.style.margin = '0';
        var closeBtn2 = createEl('button', 'btn btn-default', '关闭窗口');
        closeBtn2.type = 'button';
        closeBtn2.addEventListener('click', closeModal);
        box.appendChild(iconWrap);
        box.appendChild(title);
        box.appendChild(desc);
        box.appendChild(closeBtn2);
        threadEl.appendChild(box);
    }

    function showConversationDeleted(convId) {
        if (!convId) {
            return;
        }
        if (currentConversationId && convId !== currentConversationId) {
            removeRow(convId);
            syncCounts();
            updateFilterView();
            return;
        }
        conversationDeleted = true;
        stopThreadPoll();
        lastThreadSignature = null;
        lastThreadMaxId = 0;
        setFeedback('', '');
        renderConversationDeleted();
        if (replyForm) {
            replyForm.style.display = 'none';
        }
        if (deleteForm) {
            deleteForm.style.display = 'none';
        }
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        removeRow(convId);
        syncCounts();
        updateFilterView();
    }

    function renderMessages(messages) {
        while (threadEl.firstChild) {
            threadEl.removeChild(threadEl.firstChild);
        }
        if (!messages || messages.length === 0) {
            var emptyBox = createEl('div', 'msg-thread-state');
            var emptyIcon = createEl('i', 'fa fa-comments-o');
            emptyIcon.setAttribute('aria-hidden', 'true');
            emptyBox.appendChild(emptyIcon);
            emptyBox.appendChild(createEl('p', '', '暂无对话记录'));
            threadEl.appendChild(emptyBox);
            return;
        }
        messages.forEach(function (item) {
            var role = item.role === 'admin' ? 'admin' : (item.role === 'system' ? 'system' : 'user');
            var row = createEl('div', 'msg-bubble-row is-' + role);
            if (role !== 'system') {
                var avatar = createEl('span', 'msg-bubble-avatar is-' + role);
                avatar.setAttribute('aria-hidden', 'true');
                if (role === 'user') {
                    renderAvatar(avatar, item.avatar_url, item.avatar_char || '用');
                } else {
                    renderAvatar(avatar, item.avatar_url, item.avatar_char || '管');
                }
                row.appendChild(avatar);
            }
            var bubble = createEl('article', 'msg-bubble is-' + role);
            bubble.appendChild(createEl('div', 'msg-bubble-text', item.content));
            var timeEl = createEl('time', 'msg-bubble-time', item.date || item.time || '');
            if (item.time) {
                timeEl.title = item.time;
            }
            bubble.appendChild(timeEl);
            row.appendChild(bubble);
            threadEl.appendChild(row);
        });
        threadEl.scrollTop = threadEl.scrollHeight;
    }

    function applyMessages(messages) {
        var sig = messagesSignature(messages);
        if (sig === lastThreadSignature) {
            return;
        }
        renderMessages(messages);
        lastThreadSignature = sig;
        lastThreadMaxId = maxMessageId(messages);
    }

    function stopThreadPoll() {
        if (threadPollTimer) {
            clearTimeout(threadPollTimer);
            threadPollTimer = null;
        }
    }

    function scheduleThreadPoll(convId) {
        stopThreadPoll();
        threadPollTimer = setTimeout(function () {
            if (currentConversationId !== convId || !overlayEl || overlayEl.hidden || conversationDeleted) {
                return;
            }
            if (document.hidden || replyBusy) {
                scheduleThreadPoll(convId);
                return;
            }
            fetch('messages.php?ajax=thread&id=' + encodeURIComponent(convId), {
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json();
                })
                .then(function (data) {
                    if (currentConversationId !== convId || !overlayEl || overlayEl.hidden || conversationDeleted) {
                        return;
                    }
                    if (data && data.ok) {
                        var messages = data.messages || [];
                        if (maxMessageId(messages) >= lastThreadMaxId) {
                            applyMessages(messages);
                        }
                        if (data.conversation) {
                            if (modalNameEl) {
                                modalNameEl.textContent = '对话详情';
                            }
                            if (modalSubEl) {
                                modalSubEl.textContent = '';
                            }
                            renderAvatar(modalAvatarEl, data.conversation.avatar_url, data.conversation.avatar_char);
                            if (data.conversation.reply_target_id) {
                                replyIdInput.value = String(data.conversation.reply_target_id);
                            }
                        }
                        if (typeof data.unread_count === 'number' && countUnreadEl) {
                            countUnreadEl.textContent = String(data.unread_count);
                        }
                        markRowRead(convId);
                        scheduleThreadPoll(convId);
                    } else if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                    } else {
                        scheduleThreadPoll(convId);
                    }
                })
                .catch(function () {
                    if (currentConversationId === convId && !conversationDeleted) {
                        scheduleThreadPoll(convId);
                    }
                });
        }, THREAD_POLL_MS);
    }

    function markRowRead(convId) {
        var row = listEl ? listEl.querySelector('.msg-row[data-id="' + convId + '"]') : null;
        if (!row) {
            return;
        }
        row.setAttribute('data-unread', '0');
        row.classList.remove('is-unread');
        var dot = row.querySelector('.msg-unread-dot');
        if (dot) {
            dot.remove();
        }
    }

    function openModalShell() {
        overlayEl.hidden = false;
        overlayEl.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        stopThreadPoll();
        overlayEl.classList.remove('is-open');
        overlayEl.hidden = true;
        document.body.style.overflow = '';
        currentConversationId = 0;
        conversationDeleted = false;
        setFeedback('', '');
        if (window.history && window.history.replaceState && window.location.search.indexOf('id=') !== -1) {
            window.history.replaceState({}, '', 'messages.php');
        }
        if (lastTriggerEl && typeof lastTriggerEl.focus === 'function') {
            lastTriggerEl.focus();
        }
    }

    function openConversation(convId, triggerEl) {
        stopThreadPoll();
        lastTriggerEl = triggerEl || null;
        currentConversationId = convId;
        conversationDeleted = false;
        lastThreadSignature = null;
        lastThreadMaxId = 0;
        setFeedback('', '');
        replyTextarea.value = '';
        charCountEl.textContent = '0 / 2000';
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        replyTextarea.disabled = false;
        if (replyForm) {
            replyForm.style.display = '';
        }
        if (deleteForm) {
            deleteForm.style.display = '';
        }

        var triggerAvatarUrl = '';
        var triggerAvatarChar = '用';
        if (triggerEl) {
            var rowImg = triggerEl.querySelector('.msg-avatar img');
            var rowChar = triggerEl.querySelector('.msg-avatar > span');
            triggerAvatarUrl = rowImg ? rowImg.getAttribute('src') || '' : '';
            triggerAvatarChar = rowChar ? rowChar.textContent : '用';
        }
        modalNameEl.textContent = '对话详情';
        modalSubEl.textContent = '';
        renderAvatar(modalAvatarEl, triggerAvatarUrl, triggerAvatarChar);
        openModalShell();
        renderThreadLoading();

        fetch('messages.php?ajax=thread&id=' + encodeURIComponent(convId), {
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (currentConversationId !== convId) {
                    return;
                }
                if (!data || !data.ok) {
                    if (data && data.code === 'deleted') {
                        showConversationDeleted(convId);
                        return;
                    }
                    renderThreadError(data && data.msg ? data.msg : '会话加载失败', convId);
                    return;
                }
                var conv = data.conversation;
                modalNameEl.textContent = '对话详情';
                modalSubEl.textContent = '';
                renderAvatar(modalAvatarEl, conv.avatar_url, conv.avatar_char);
                replyIdInput.value = String(conv.reply_target_id || conv.id);
                deleteIdInput.value = String(conv.id);
                replySubmitBtn.disabled = false;
                deleteBtn.disabled = false;
                applyMessages(data.messages);
                markRowRead(conv.id);
                if (countUnreadEl && typeof data.unread_count === 'number') {
                    countUnreadEl.textContent = String(data.unread_count);
                }
                updateFilterView();
                scheduleThreadPoll(convId);
            })
            .catch(function () {
                if (currentConversationId === convId) {
                    renderThreadError('网络异常，未能读取会话内容', convId);
                }
            });
    }

    if (searchInput) {
        searchInput.addEventListener('input', updateFilterView);
    }

    if (clearSearchBtn) {
        clearSearchBtn.addEventListener('click', function () {
            searchInput.value = '';
            updateFilterView();
            searchInput.focus();
        });
    }

    filterButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeFilter = btn.getAttribute('data-filter') || 'all';
            filterButtons.forEach(function (item) {
                var selected = item === btn;
                item.classList.toggle('is-active', selected);
                item.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });
            updateFilterView();
        });
    });

    if (resetFiltersBtn) {
        resetFiltersBtn.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
            }
            activeFilter = 'all';
            filterButtons.forEach(function (item) {
                var selected = item.getAttribute('data-filter') === 'all';
                item.classList.toggle('is-active', selected);
                item.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });
            updateFilterView();
        });
    }

    if (listEl) {
        listEl.addEventListener('click', function (e) {
            var row = e.target.closest('.msg-row');
            if (!row) {
                return;
            }
            e.preventDefault();
            var id = parseInt(row.getAttribute('data-id') || '0', 10);
            if (id > 0) {
                openConversation(id, row);
            }
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', closeModal);
    }

    if (overlayEl) {
        overlayEl.addEventListener('click', function (e) {
            if (e.target === overlayEl) {
                closeModal();
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && overlayEl && !overlayEl.hidden) {
            closeModal();
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshList().catch(function () {});
        }
    });

    if (replyTextarea) {
        replyTextarea.addEventListener('input', function () {
            charCountEl.textContent = replyTextarea.value.length + ' / 2000';
        });
        replyTextarea.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                if (!replySubmitBtn.disabled) {
                    replyForm.requestSubmit ? replyForm.requestSubmit() : replyForm.dispatchEvent(new Event('submit', { cancelable: true }));
                }
            }
        });
    }

    if (replyForm) {
        replyForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (conversationDeleted) {
                return;
            }
            var text = replyTextarea.value.trim();
            if (!text) {
                setFeedback('error', '回复内容不能为空。');
                replyTextarea.focus();
                return;
            }
            setFeedback('', '');
            replyBusy = true;
            replySubmitBtn.disabled = true;
            var formData = new FormData(replyForm);
            formData.append('ajax', '1');

            fetch('messages.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json();
                })
                .then(function (data) {
                    replyBusy = false;
                    replySubmitBtn.disabled = false;
                    if (!data || !data.ok) {
                        if (data && data.code === 'deleted' && currentConversationId) {
                            showConversationDeleted(currentConversationId);
                            return;
                        }
                        setFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                        return;
                    }
                    replyTextarea.value = '';
                    charCountEl.textContent = '0 / 2000';
                    setFeedback('success', data.msg || '回复已发送。');
                    if (data.reply_target_id) {
                        replyIdInput.value = String(data.reply_target_id);
                    }
                    applyMessages(data.messages);
                    markRowRead(data.conversation_id);
                    if (typeof data.unread_count === 'number' && countUnreadEl) {
                        countUnreadEl.textContent = String(data.unread_count);
                    }
                    refreshList().catch(function () {});
                    updateFilterView();
                })
                .catch(function () {
                    replyBusy = false;
                    replySubmitBtn.disabled = false;
                    setFeedback('error', '网络异常，发送失败。');
                });
        });
    }

    if (deleteForm) {
        deleteForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!window.confirm('确定删除这个会话？删除后将从消息列表移除。')) {
                return;
            }
            deleteBtn.disabled = true;
            var convId = parseInt(deleteIdInput.value || '0', 10);
            var formData = new FormData(deleteForm);
            formData.append('ajax', '1');

            fetch('messages.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json();
                })
                .then(function (data) {
                    deleteBtn.disabled = false;
                    if (!data || !data.ok) {
                        if (data && data.code === 'deleted' && currentConversationId) {
                            showConversationDeleted(currentConversationId);
                            return;
                        }
                        setFeedback('error', data && data.msg ? data.msg : '删除失败，请稍后重试。');
                        return;
                    }
                    removeRow(convId);
                    lastTriggerEl = null;
                    closeModal();
                    syncCounts();
                    updateFilterView();
                    refreshList().catch(function () {});
                })
                .catch(function () {
                    deleteBtn.disabled = false;
                    setFeedback('error', '网络异常，删除失败。');
                });
        });
    }

    if (initialOpenId > 0 && listEl) {
        var initialRow = listEl.querySelector('.msg-row[data-id="' + initialOpenId + '"]');
        if (initialRow) {
            openConversation(initialOpenId, initialRow);
        }
    }

    scheduleListPoll();
})();
