(function () {
    var createEl = window.MessageUtils.createEl;
    var messagesSignature = window.MessageUtils.messagesSignature;
    var maxMessageId = window.MessageUtils.maxMessageId;

    var initialOpenId = window.INBOX_DATA.initialOpenId;
    var initialList = window.INBOX_DATA.initialList;
    var defaultAvatar = window.INBOX_DATA.defaultAvatar;
    var rowsEl = document.getElementById('inbox-rows');
    var emptyEl = document.getElementById('inbox-empty');
    var listCountEl = document.getElementById('inbox-list-count');
    var composeEl = document.getElementById('inbox-compose');
    var composeForm = document.getElementById('inbox-compose-form');
    var composeSubmitBtn = document.getElementById('inbox-compose-submit');
    var composeFeedbackEl = document.getElementById('inbox-compose-feedback');
    var composeSubject = document.getElementById('inbox-compose-subject');
    var composeContent = document.getElementById('inbox-compose-content');
    var overlayEl = document.getElementById('inbox-modal-overlay');
    var closeBtn = document.getElementById('inbox-modal-close');
    var deleteBtn = document.getElementById('inbox-modal-delete');
    var modalAvatarEl = document.getElementById('inbox-modal-avatar');
    var modalTitleEl = document.getElementById('inbox-modal-title');
    var modalSubEl = document.getElementById('inbox-modal-sub');
    var threadEl = document.getElementById('inbox-modal-thread');
    var feedbackEl = document.getElementById('inbox-modal-feedback');
    var replyForm = document.getElementById('inbox-reply-form');
    var replyIdInput = document.getElementById('inbox-reply-id');
    var replyTextarea = document.getElementById('inbox-reply-content');
    var replySubmitBtn = document.getElementById('inbox-reply-submit');
    var charCountEl = document.getElementById('inbox-char-count');

    var currentConversationId = 0;
    var lastTriggerEl = null;
    var lastListJson = JSON.stringify(initialList || []);
    var lastThreadSignature = null;
    var lastThreadMaxId = 0;
    var conversationDeleted = false;
    var replyBusy = false;
    var composeBusy = false;
    var threadPollTimer = null;
    var listPollTimer = null;
    var THREAD_POLL_MS = 4000;
    var LIST_POLL_MS = 5000;

    function clearNode(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function setFeedback(type, text) {
        if (!text) {
            feedbackEl.hidden = true;
            feedbackEl.textContent = '';
            feedbackEl.className = 'inbox-modal-feedback';
            return;
        }
        feedbackEl.className = 'inbox-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        feedbackEl.textContent = text;
        feedbackEl.hidden = false;
    }

    function setComposeFeedback(type, text) {
        if (!composeFeedbackEl) {
            return;
        }
        if (!text) {
            composeFeedbackEl.hidden = true;
            composeFeedbackEl.textContent = '';
            composeFeedbackEl.className = 'inbox-modal-feedback';
            return;
        }
        composeFeedbackEl.className = 'inbox-modal-feedback ' + (type === 'error' ? 'is-error' : 'is-success');
        composeFeedbackEl.textContent = text;
        composeFeedbackEl.hidden = false;
    }

    function renderAvatar(container, avatarUrl, avatarChar) {
        clearNode(container);
        var img = document.createElement('img');
        img.alt = '';
        img.src = avatarUrl || defaultAvatar;
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = defaultAvatar;
                return;
            }
            img.remove();
        };
        container.appendChild(img);
        container.appendChild(createEl('span', '', avatarChar || '管'));
    }

    function syncUnreadUI(count) {
        var heroUnread = document.getElementById('inbox-hero-unread');
        if (heroUnread) {
            heroUnread.textContent = String(count);
        }
        var heroChip = document.getElementById('inbox-hero-chip');
        if (heroChip) {
            heroChip.classList.toggle('ol-chip--brand', count > 0);
        }
        var navCount = document.querySelector('.cb-nav a[href*="user/inbox.php"] .cb-nav-count');
        if (navCount) {
            navCount.textContent = String(count);
            navCount.style.display = count > 0 ? '' : 'none';
        }
        var drawerLink = document.querySelector('.cb-drawer-nav a[href*="user/inbox.php"] span');
        if (drawerLink) {
            drawerLink.textContent = count > 0 ? '消息 (' + count + ')' : '消息';
        }
    }

    function buildRow(item) {
        var row = createEl('a', 'inbox-item' + (item.unread ? ' is-unread' : ''));
        row.href = '?id=' + encodeURIComponent(item.id);
        row.setAttribute('data-id', String(item.id));
        row.setAttribute('data-unread', item.unread ? '1' : '0');
        var avatar = createEl('span', 'inbox-avatar');
        avatar.setAttribute('aria-hidden', 'true');
        var img = document.createElement('img');
        img.alt = '';
        img.src = item.avatar_url || defaultAvatar;
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = defaultAvatar;
                return;
            }
            img.remove();
        };
        avatar.appendChild(img);
        avatar.appendChild(createEl('span', '', item.avatar_char || '管'));
        if (item.unread) {
            var dot = createEl('i', 'inbox-unread-dot');
            dot.setAttribute('aria-label', '未读');
            avatar.appendChild(dot);
        }
        row.appendChild(avatar);
        var body = createEl('span', 'inbox-item-body');
        var top = createEl('span', 'inbox-item-top');
        top.appendChild(createEl('span', 'inbox-item-title', item.title || '消息'));
        var timeEl = createEl('time', 'inbox-item-time', item.date || item.full_time || '');
        timeEl.title = item.full_time || item.date || '';
        top.appendChild(timeEl);
        body.appendChild(top);
        body.appendChild(createEl('span', 'inbox-item-preview', item.preview || '（空消息）'));
        row.appendChild(body);
        return row;
    }

    function updateListVisibility() {
        var count = rowsEl ? rowsEl.querySelectorAll('.inbox-item').length : 0;
        if (listCountEl) {
            listCountEl.textContent = String(count);
        }
        if (rowsEl) {
            rowsEl.hidden = count === 0;
        }
        if (emptyEl) {
            emptyEl.hidden = count > 0;
        }
    }

    function renderList(items) {
        if (!rowsEl) {
            return;
        }
        clearNode(rowsEl);
        (items || []).forEach(function (item) {
            rowsEl.appendChild(buildRow(item));
        });
        updateListVisibility();
    }

    function removeRow(convId) {
        if (!rowsEl) {
            return;
        }
        var row = rowsEl.querySelector('.inbox-item[data-id="' + convId + '"]');
        if (row) {
            row.remove();
        }
        updateListVisibility();
    }

    function refreshList() {
        return fetch('inbox.php?ajax=list', {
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
                }
                if (typeof data.unread_count === 'number') {
                    syncUnreadUI(data.unread_count);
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

    function markRowRead(convId) {
        if (!rowsEl) {
            return;
        }
        var row = rowsEl.querySelector('.inbox-item[data-id="' + convId + '"]');
        if (!row) {
            return;
        }
        row.setAttribute('data-unread', '0');
        row.classList.remove('is-unread');
        var dot = row.querySelector('.inbox-unread-dot');
        if (dot) {
            dot.remove();
        }
    }

    function renderThreadLoading() {
        clearNode(threadEl);
        var box = createEl('div', 'inbox-thread-state');
        var icon = createEl('i', 'fa fa-spinner fa-spin fa-2x');
        var text = createEl('p', '', '正在加载聊天记录...');
        box.appendChild(icon);
        box.appendChild(text);
        threadEl.appendChild(box);
    }

    function renderThreadError(message, convId) {
        clearNode(threadEl);
        var box = createEl('div', 'inbox-thread-state');
        var icon = createEl('i', 'fa fa-exclamation-circle');
        var text = createEl('p', '', message || '请检查网络后重试');
        var retryBtn = createEl('button', 'ol-btn ol-btn--secondary', '重新加载');
        retryBtn.type = 'button';
        retryBtn.addEventListener('click', function () {
            openConversation(convId, lastTriggerEl);
        });
        box.appendChild(icon);
        box.appendChild(text);
        box.appendChild(retryBtn);
        threadEl.appendChild(box);
    }

    function renderConversationDeleted() {
        clearNode(threadEl);
        var box = createEl('div', 'inbox-thread-state');
        var icon = createEl('i', 'fa fa-trash-o');
        var title = createEl('h3', '', '该对话已被删除');
        title.style.fontSize = '15px';
        title.style.margin = '0 0 6px';
        var text = createEl('p', '', '管理员已删除该对话，请关闭窗口后重新发起对话。');
        var reinitBtn = createEl('button', 'ol-btn ol-btn--primary', '重新发起对话');
        reinitBtn.type = 'button';
        reinitBtn.addEventListener('click', function () {
            closeModal();
            openCompose();
        });
        box.appendChild(icon);
        box.appendChild(title);
        box.appendChild(text);
        box.appendChild(reinitBtn);
        threadEl.appendChild(box);
    }

    function openCompose() {
        if (composeEl) {
            composeEl.open = true;
            if (typeof composeEl.scrollIntoView === 'function') {
                composeEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
        if (composeSubject) {
            composeSubject.focus();
        }
    }

    function showConversationDeleted(convId) {
        if (!convId) {
            return;
        }
        if (currentConversationId && convId !== currentConversationId) {
            removeRow(convId);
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
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        deleteBtn.style.display = 'none';
        removeRow(convId);
    }

    function renderMessages(messages) {
        clearNode(threadEl);
        if (!messages || messages.length === 0) {
            var emptyBox = createEl('div', 'inbox-thread-state');
            emptyBox.appendChild(createEl('i', 'fa fa-comments-o'));
            emptyBox.appendChild(createEl('p', '', '暂无消息'));
            threadEl.appendChild(emptyBox);
            return;
        }
        messages.forEach(function (item) {
            var role = item.role === 'admin' ? 'admin' : (item.role === 'system' ? 'system' : 'user');
            var row = createEl('div', 'inbox-bubble-row is-' + role);
            if (role !== 'system') {
                var avatar = createEl('span', 'inbox-bubble-avatar is-' + role);
                avatar.setAttribute('aria-hidden', 'true');
                renderAvatar(avatar, item.avatar_url, item.avatar_char || (role === 'admin' ? '管' : '我'));
                row.appendChild(avatar);
            }
            var bubble = createEl('article', 'inbox-bubble is-' + role);
            bubble.appendChild(createEl('div', 'inbox-bubble-text', item.content));
            var timeEl = createEl('time', 'inbox-bubble-time', item.date || item.time || '');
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
            fetch('inbox.php?ajax=thread&id=' + encodeURIComponent(convId), {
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
                            modalTitleEl.textContent = data.conversation.title || '消息';
                            modalSubEl.textContent = data.conversation.subtitle || '';
                            renderAvatar(modalAvatarEl, data.conversation.avatar_url, data.conversation.avatar_char || '管');
                        }
                        if (typeof data.unread_count === 'number') {
                            syncUnreadUI(data.unread_count);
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
            window.history.replaceState({}, '', 'inbox.php');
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
        replyTextarea.disabled = false;
        charCountEl.textContent = '0 / 2000';
        replySubmitBtn.disabled = true;
        deleteBtn.disabled = true;
        deleteBtn.style.display = '';
        if (replyForm) {
            replyForm.style.display = '';
        }

        var triggerAvatarUrl = '';
        var triggerAvatarChar = '管';
        if (triggerEl) {
            var rowImg = triggerEl.querySelector('.inbox-avatar img');
            var rowChar = triggerEl.querySelector('.inbox-avatar > span');
            triggerAvatarUrl = rowImg ? rowImg.getAttribute('src') || '' : '';
            triggerAvatarChar = rowChar ? rowChar.textContent : '管';
        }
        modalTitleEl.textContent = '消息';
        modalSubEl.textContent = '';
        renderAvatar(modalAvatarEl, triggerAvatarUrl, triggerAvatarChar);
        openModalShell();
        renderThreadLoading();

        fetch('inbox.php?ajax=thread&id=' + encodeURIComponent(convId), {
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
                    renderThreadError(data && data.msg ? data.msg : '加载失败', convId);
                    return;
                }
                var conv = data.conversation;
                modalTitleEl.textContent = conv.title || '消息';
                modalSubEl.textContent = conv.subtitle || '';
                renderAvatar(modalAvatarEl, conv.avatar_url, conv.avatar_char || '管');
                replyIdInput.value = String(conv.id);
                replySubmitBtn.disabled = false;
                deleteBtn.disabled = false;
                applyMessages(data.messages);
                markRowRead(conv.id);
                if (typeof data.unread_count === 'number') {
                    syncUnreadUI(data.unread_count);
                }
                scheduleThreadPoll(convId);
            })
            .catch(function () {
                if (currentConversationId === convId) {
                    renderThreadError('网络异常，未能读取聊天记录', convId);
                }
            });
    }

    if (rowsEl) {
        rowsEl.addEventListener('click', function (e) {
            var row = e.target.closest('.inbox-item');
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

    function sendReply(payload) {
        replyBusy = true;
        replySubmitBtn.disabled = true;
        var formData = new FormData(replyForm);
        formData.append('ajax', '1');
        if (payload) {
            formData.append('verify_payload', JSON.stringify(payload));
        }
        fetch('inbox.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok) {
                    replyBusy = false;
                    replySubmitBtn.disabled = false;
                    if (data && data.code === 'verify_required') {
                        openReplyVerify();
                        return;
                    }
                    if (data && data.code === 'deleted' && currentConversationId) {
                        showConversationDeleted(currentConversationId);
                        return;
                    }
                    setFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                    return;
                }
                replyBusy = false;
                replySubmitBtn.disabled = false;
                replyTextarea.value = '';
                charCountEl.textContent = '0 / 2000';
                applyMessages(data.messages);
                markRowRead(data.conversation_id);
                if (typeof data.unread_count === 'number') {
                    syncUnreadUI(data.unread_count);
                }
                setFeedback('', '');
                refreshList().catch(function () {});
            })
            .catch(function () {
                replyBusy = false;
                replySubmitBtn.disabled = false;
                setFeedback('error', '网络异常，发送失败。');
            });
    }

    function openReplyVerify() {
        if (!window.CBVerify || !window.CBVerify.isEnabled()) {
            setFeedback('error', '发送过于频繁，请稍后再试。');
            return;
        }
        replyBusy = true;
        replySubmitBtn.disabled = true;
        window.CBVerify.open({
            action: 'message',
            title: '消息发送验证',
            description: '发送较为频繁，请完成人机验证后继续发送'
        }).then(function (payload) {
            if (!payload) {
                replyBusy = false;
                replySubmitBtn.disabled = false;
                return;
            }
            sendReply(payload);
        });
    }

    if (replyForm) {
        replyForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (conversationDeleted || replyBusy) {
                return;
            }
            var text = replyTextarea.value.trim();
            if (!text) {
                setFeedback('error', '消息内容不能为空。');
                replyTextarea.focus();
                return;
            }
            setFeedback('', '');
            sendReply(null);
        });
    }

    function sendCompose(payload) {
        composeBusy = true;
        if (composeSubmitBtn) {
            composeSubmitBtn.disabled = true;
        }
        var formData = new FormData(composeForm);
        formData.append('ajax', '1');
        if (payload) {
            formData.append('verify_payload', JSON.stringify(payload));
        }
        fetch('inbox.php', {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {
                if (!data || !data.ok) {
                    composeBusy = false;
                    if (composeSubmitBtn) {
                        composeSubmitBtn.disabled = false;
                    }
                    if (data && data.code === 'verify_required') {
                        openComposeVerify();
                        return;
                    }
                    setComposeFeedback('error', data && data.msg ? data.msg : '发送失败，请稍后重试。');
                    return;
                }
                window.location.href = 'inbox.php?id=' + encodeURIComponent(data.conversation_id);
            })
            .catch(function () {
                composeBusy = false;
                if (composeSubmitBtn) {
                    composeSubmitBtn.disabled = false;
                }
                setComposeFeedback('error', '网络异常，发送失败。');
            });
    }

    function openComposeVerify() {
        if (!window.CBVerify || !window.CBVerify.isEnabled()) {
            setComposeFeedback('error', '发送过于频繁，请稍后再试。');
            return;
        }
        composeBusy = true;
        if (composeSubmitBtn) {
            composeSubmitBtn.disabled = true;
        }
        window.CBVerify.open({
            action: 'message',
            title: '消息发送验证',
            description: '发送较为频繁，请完成人机验证后继续发送'
        }).then(function (payload) {
            if (!payload) {
                composeBusy = false;
                if (composeSubmitBtn) {
                    composeSubmitBtn.disabled = false;
                }
                return;
            }
            sendCompose(payload);
        });
    }

    if (composeForm) {
        composeForm.addEventListener('submit', function (e) {
            e.preventDefault();
            if (composeBusy) {
                return;
            }
            var subjectValue = composeSubject ? composeSubject.value.trim() : '';
            var contentValue = composeContent ? composeContent.value.trim() : '';
            setComposeFeedback('', '');
            if (!subjectValue) {
                setComposeFeedback('error', '请填写消息主题。');
                if (composeSubject) {
                    composeSubject.focus();
                }
                return;
            }
            if (!contentValue) {
                setComposeFeedback('error', '消息内容不能为空。');
                if (composeContent) {
                    composeContent.focus();
                }
                return;
            }
            sendCompose(null);
        });
    }

    if (deleteBtn) {
        deleteBtn.addEventListener('click', function () {
            if (!currentConversationId || conversationDeleted) {
                return;
            }
            if (!window.confirm('确定删除这条对话？删除后将不再显示在消息列表中。')) {
                return;
            }
            deleteBtn.disabled = true;
            var convId = currentConversationId;
            var formData = new FormData();
            formData.append('action', 'delete');
            formData.append('csrf_token', replyForm.querySelector('input[name="csrf_token"]').value);
            formData.append('id', String(convId));
            formData.append('ajax', '1');

            fetch('inbox.php', {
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
                    if (typeof data.unread_count === 'number') {
                        syncUnreadUI(data.unread_count);
                    }
                    refreshList().catch(function () {});
                })
                .catch(function () {
                    deleteBtn.disabled = false;
                    setFeedback('error', '网络异常，删除失败。');
                });
        });
    }

    if (initialOpenId > 0 && rowsEl) {
        var initialRow = rowsEl.querySelector('.inbox-item[data-id="' + initialOpenId + '"]');
        if (initialRow) {
            openConversation(initialOpenId, initialRow);
        }
    }

    updateListVisibility();
    scheduleListPoll();
})();
