(function (window, document) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const MU = window.MessageUtils = window.MessageUtils || {};

    function createAvatarImage(avatarUrl, fallbackUrl) {
        const img = document.createElement('img');
        img.alt = '';
        img.src = avatarUrl || fallbackUrl;
        img.addEventListener('error', function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = fallbackUrl;
                return;
            }
            img.remove();
        });
        return img;
    }

    function renderAvatar(container, avatarUrl, avatarChar, fallbackUrl, fallbackChar) {
        KD.clearNode(container);
        container.appendChild(createAvatarImage(avatarUrl, fallbackUrl));
        container.appendChild(KD.createEl('span', '', avatarChar || fallbackChar || ''));
    }

    function setFeedback(el, type, text, baseClass) {
        if (!el) {
            return;
        }
        if (!text) {
            el.hidden = true;
            el.textContent = '';
            el.className = baseClass;
            return;
        }
        el.className = baseClass + ' ' + (type === 'error' ? 'is-error' : 'is-success');
        el.textContent = text;
        el.hidden = false;
    }

    function createRenderer(options) {
        const cfg = options.cfg;
        const dom = options.dom;
        const classes = options.classes;
        const threadState = options.threadState;
        const getState = options.getState;

        function createAvatar(avatarUrl) {
            return createAvatarImage(avatarUrl, cfg.defaultAvatar);
        }

        function renderThreadAvatar(container, avatarUrl, avatarChar) {
            renderAvatar(container, avatarUrl, avatarChar, cfg.defaultAvatar, cfg.threadAvatarFallbackChar);
        }

        function setFeedbackText(type, text) {
            setFeedback(dom.feedbackEl, type, text, classes.feedback);
        }

        function setComposeFeedback(type, text) {
            setFeedback(dom.composeFeedbackEl, type, text, classes.feedback);
        }

        function buildRow(item) {
            const row = KD.createEl('a', classes.row + (item.unread ? ' ' + classes.rowUnread : ''));
            row.href = '?id=' + encodeURIComponent(item.id);
            row.setAttribute('data-id', String(item.id));
            row.setAttribute('data-unread', item.unread ? '1' : '0');
            if (cfg.searchAttr) {
                row.setAttribute(cfg.searchAttr, item.search || '');
            }

            const avatar = KD.createEl('span', classes.avatar);
            avatar.setAttribute('aria-hidden', 'true');
            avatar.appendChild(createAvatar(item.avatar_url));
            avatar.appendChild(KD.createEl('span', '', item.avatar_char || cfg.rowAvatarFallbackChar));
            if (item.unread) {
                const dot = KD.createEl('i', classes.unreadDot);
                dot.setAttribute('aria-label', '未读');
                avatar.appendChild(dot);
            }
            row.appendChild(avatar);

            const body = KD.createEl('span', classes.rowBody);
            const timeText = item.date || item.full_time || '';
            if (cfg.rowLayout === 'user') {
                const top = KD.createEl('span', classes.rowTop);
                top.appendChild(KD.createEl('span', classes.rowTitle, item.title || '消息'));
                const timeEl = KD.createEl('time', classes.rowTime, timeText);
                timeEl.title = item.full_time || item.date || '';
                top.appendChild(timeEl);
                body.appendChild(top);
                body.appendChild(KD.createEl('span', classes.rowPreview, item.preview || '（空消息）'));
            } else {
                body.appendChild(KD.createEl('span', classes.rowName, item.display_name || '用户'));
                body.appendChild(KD.createEl('span', classes.rowPreview, item.preview || '（空消息）'));
                const timeEl = KD.createEl('time', classes.rowTime, timeText);
                timeEl.title = item.full_time || item.date || '';
                body.appendChild(timeEl);
            }
            row.appendChild(body);
            return row;
        }

        function renderList(items) {
            if (!dom.listEl) {
                return;
            }
            KD.clearNode(dom.listEl);
            (items || []).forEach(function (item) {
                dom.listEl.appendChild(buildRow(item));
            });
            if (typeof options.afterRowsChange === 'function') {
                options.afterRowsChange();
            }
        }

        function renderStateBox(stateOptions) {
            KD.clearNode(dom.threadEl);
            const box = KD.createEl('div', threadState.boxClass);
            if (stateOptions.icon) {
                const icon = KD.createEl('i', stateOptions.icon);
                if (cfg.mode === 'admin' && stateOptions.ariaHidden) {
                    icon.setAttribute('aria-hidden', 'true');
                }
                if (stateOptions.wrapIcon && threadState.wrapStateIcon) {
                    const wrap = KD.createEl('div', threadState.iconWrapClass);
                    if (threadState.iconWrapStyle) {
                        Object.assign(wrap.style, threadState.iconWrapStyle);
                    }
                    wrap.appendChild(icon);
                    box.appendChild(wrap);
                } else {
                    box.appendChild(icon);
                }
            }
            if (stateOptions.title) {
                const title = KD.createEl('h3', '', stateOptions.title);
                if (threadState.titleStyle) {
                    Object.assign(title.style, threadState.titleStyle);
                }
                box.appendChild(title);
            }
            if (stateOptions.description) {
                const desc = KD.createEl('p', '', stateOptions.description);
                if (stateOptions.descriptionStyle) {
                    Object.assign(desc.style, stateOptions.descriptionStyle);
                } else if (stateOptions.wrapIcon && threadState.stateDescStyle) {
                    Object.assign(desc.style, threadState.stateDescStyle);
                }
                box.appendChild(desc);
            }
            if (stateOptions.buttonLabel) {
                const button = KD.createEl('button', stateOptions.buttonClass, stateOptions.buttonLabel);
                button.type = 'button';
                button.addEventListener('click', stateOptions.onClick);
                box.appendChild(button);
            }
            dom.threadEl.appendChild(box);
        }

        function renderThreadLoading() {
            renderStateBox({
                icon: threadState.loadingIcon,
                description: threadState.loadingText,
                descriptionStyle: threadState.loadingTextStyle || null
            });
        }

        function renderThreadError(message, convId) {
            renderStateBox({
                icon: threadState.errorIcon,
                title: threadState.errorTitle,
                description: message || threadState.errorDefaultMessage,
                buttonLabel: threadState.errorButtonLabel,
                buttonClass: threadState.errorButtonClass,
                wrapIcon: true,
                onClick: function () {
                    options.openConversation(convId, getState().lastTriggerEl);
                }
            });
        }

        function renderConversationDeleted() {
            renderStateBox({
                icon: threadState.deletedIcon,
                title: threadState.deletedTitle,
                description: threadState.deletedDesc,
                buttonLabel: threadState.deletedButtonLabel,
                buttonClass: threadState.deletedButtonClass,
                wrapIcon: true,
                onClick: function () {
                    if (threadState.deletedAction === 'compose') {
                        options.closeModal();
                        options.openCompose();
                        return;
                    }
                    options.closeModal();
                }
            });
        }

        function renderMessages(messages) {
            KD.clearNode(dom.threadEl);
            if (!messages || messages.length === 0) {
                renderStateBox({
                    icon: threadState.emptyIcon,
                    description: threadState.emptyText,
                    ariaHidden: true
                });
                return;
            }
            messages.forEach(function (item) {
                const role = item.role === 'admin' ? 'admin' : (item.role === 'system' ? 'system' : 'user');
                const row = KD.createEl('div', classes.bubbleRow + ' is-' + role);
                if (role !== 'system') {
                    const avatar = KD.createEl('span', classes.bubbleAvatar + ' is-' + role);
                    avatar.setAttribute('aria-hidden', 'true');
                    renderThreadAvatar(avatar, item.avatar_url, item.avatar_char || cfg.threadCharForRole(role));
                    row.appendChild(avatar);
                }
                const bubble = KD.createEl('article', classes.bubble + ' is-' + role);
                bubble.appendChild(KD.createEl('div', classes.bubbleText, item.content));
                const timeEl = KD.createEl('time', classes.bubbleTime, item.date || item.time || '');
                if (item.time) {
                    timeEl.title = item.time;
                }
                bubble.appendChild(timeEl);
                row.appendChild(bubble);
                dom.threadEl.appendChild(row);
            });
            dom.threadEl.scrollTop = dom.threadEl.scrollHeight;
        }

        function applyConversationMeta(conversation) {
            const meta = cfg.conversationMeta(conversation);
            dom.modalTitleEl.textContent = meta.title || '';
            dom.modalSubEl.textContent = meta.subtitle || '';
            renderThreadAvatar(dom.modalAvatarEl, conversation.avatar_url, meta.avatarChar);
            if (meta.replyId !== undefined && meta.replyId !== null) {
                dom.replyIdInput.value = String(meta.replyId);
            }
            if (meta.deleteId !== undefined && meta.deleteId !== null && dom.deleteIdInput) {
                dom.deleteIdInput.value = String(meta.deleteId);
            }
        }

        return {
            createAvatar: createAvatar,
            renderThreadAvatar: renderThreadAvatar,
            setFeedbackText: setFeedbackText,
            setComposeFeedback: setComposeFeedback,
            buildRow: buildRow,
            renderList: renderList,
            renderThreadLoading: renderThreadLoading,
            renderThreadError: renderThreadError,
            renderConversationDeleted: renderConversationDeleted,
            renderMessages: renderMessages,
            applyConversationMeta: applyConversationMeta
        };
    }

    MU.render = {
        createAvatarImage: createAvatarImage,
        renderAvatar: renderAvatar,
        setFeedback: setFeedback,
        createRenderer: createRenderer
    };
})(window, document);
