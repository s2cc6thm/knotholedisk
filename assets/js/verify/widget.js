(function (window, document) {
    'use strict';

    const verify = window.KD.verify;
    const config = window.CB_VERIFY || {};

    let modal = null;
    let eventsBound = false;
    let activeRequest = null;

    function isEnabled() {
        return verify.isEnabled(config);
    }

    function createModal() {
        const overlay = document.createElement('div');
        overlay.className = 'cb-vf-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'cbVfTitle');
        overlay.setAttribute('aria-hidden', 'true');

        const dialog = document.createElement('div');
        dialog.className = 'cb-vf-dialog';
        dialog.setAttribute('role', 'document');

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'cb-vf-close';
        closeBtn.setAttribute('aria-label', '关闭验证');
        closeBtn.innerHTML = '&times;';

        const head = document.createElement('div');
        head.className = 'cb-vf-head';

        const icon = document.createElement('span');
        icon.className = 'cb-vf-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
            'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
            '<path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3z"></path>' +
            '<polyline points="9 12 11 14 15 10"></polyline></svg>';

        const headText = document.createElement('div');
        const title = document.createElement('h2');
        title.className = 'cb-vf-title';
        title.id = 'cbVfTitle';
        title.textContent = '安全验证';
        const desc = document.createElement('p');
        desc.className = 'cb-vf-desc';
        desc.textContent = '请完成人机验证后继续操作';
        headText.appendChild(title);
        headText.appendChild(desc);
        head.appendChild(icon);
        head.appendChild(headText);

        const widget = document.createElement('div');
        widget.className = 'cb-vf-widget';

        const status = document.createElement('div');
        status.className = 'cb-vf-status';
        status.hidden = true;

        const retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'cb-vf-retry';
        retry.textContent = '重新加载验证';
        retry.hidden = true;

        dialog.appendChild(closeBtn);
        dialog.appendChild(head);
        dialog.appendChild(widget);
        dialog.appendChild(status);
        dialog.appendChild(retry);
        overlay.appendChild(dialog);
        document.body.appendChild(overlay);

        return {
            overlay: overlay,
            dialog: dialog,
            closeBtn: closeBtn,
            widget: widget,
            title: title,
            desc: desc,
            status: status,
            retry: retry
        };
    }

    function ensureModal() {
        if (!modal) {
            modal = createModal();
        }
        if (!eventsBound) {
            eventsBound = true;
            modal.closeBtn.addEventListener('click', closeActive);
            modal.overlay.addEventListener('click', function (e) {
                if (e.target === modal.overlay) closeActive();
            });
            modal.retry.addEventListener('click', function () {
                if (activeRequest) renderProvider(activeRequest);
            });
        }
        return modal;
    }

    function setStatus(text, isError) {
        if (!modal) return;
        if (!text) {
            modal.status.hidden = true;
            modal.status.textContent = '';
            modal.status.className = 'cb-vf-status';
            modal.retry.hidden = true;
            return;
        }
        modal.status.hidden = false;
        modal.status.textContent = text;
        modal.status.className = 'cb-vf-status' + (isError ? ' is-error' : '');
        modal.retry.hidden = !isError;
    }

    function clearProvider(request) {
        if (!request) return;
        if (request.loadTimer) {
            window.clearTimeout(request.loadTimer);
            request.loadTimer = null;
        }
        if (typeof request.cleanup === 'function') {
            try {
                request.cleanup();
            } catch (e) {}
            request.cleanup = null;
        }
        if (modal) {
            verify.clearNode(modal.widget);
        }
    }

    function finish(request, payload) {
        if (activeRequest !== request) return;
        activeRequest = null;
        clearProvider(request);
        setStatus('', false);
        modal.overlay.classList.remove('is-open', 'is-loading');
        modal.overlay.setAttribute('aria-hidden', 'true');
        document.documentElement.classList.remove('cb-vf-open');
        document.removeEventListener('keydown', request.onKeydown, true);
        if (request.previousFocus && typeof request.previousFocus.focus === 'function') {
            try {
                request.previousFocus.focus();
            } catch (e) {}
        }
        request.resolve(payload || null);
    }

    function closeActive() {
        if (activeRequest) {
            finish(activeRequest, null);
        }
    }

    function markReady(request) {
        if (activeRequest !== request) return;
        request.ready = true;
        if (request.loadTimer) {
            window.clearTimeout(request.loadTimer);
            request.loadTimer = null;
        }
        modal.overlay.classList.remove('is-loading');
        setStatus('', false);
    }

    function failProvider(request, message) {
        if (activeRequest !== request) return;
        clearProvider(request);
        modal.overlay.classList.remove('is-loading');
        setStatus(message || '验证失败，请重试', true);
    }

    function renderProvider(request) {
        const ui = ensureModal();
        clearProvider(request);
        request.ready = false;
        setStatus('正在加载验证组件...', false);
        ui.overlay.classList.add('is-loading');
        request.loadTimer = window.setTimeout(function () {
            if (activeRequest === request && !request.ready) {
                failProvider(request, '验证组件加载超时，请检查网络后重试');
            }
        }, 15000);
        verify.loadScript(config.provider).then(function () {
            if (activeRequest !== request) return;
            try {
                verify.render(config.provider, {
                    config: config,
                    request: request,
                    container: ui.widget,
                    isActive: function () { return activeRequest === request; },
                    ready: function () { markReady(request); },
                    success: function (payload) { finish(request, payload); },
                    fail: function (message) { failProvider(request, message); }
                });
            } catch (e) {
                failProvider(request, '验证组件加载失败，请检查网络后重试');
            }
        }).catch(function () {
            if (activeRequest === request) {
                failProvider(request, '验证组件加载失败，请检查网络后重试');
            }
        });
    }

    function open(options) {
        const opts = options || {};
        if (!isEnabled()) {
            return Promise.resolve(null);
        }
        closeActive();
        const ui = ensureModal();
        return new Promise(function (resolve) {
            const request = {
                resolve: resolve,
                action: opts.action || '',
                previousFocus: document.activeElement,
                cleanup: null,
                loadTimer: null,
                ready: false,
                onKeydown: function (e) {
                    if (e.key === 'Escape') {
                        e.preventDefault();
                        closeActive();
                    }
                }
            };
            activeRequest = request;
            ui.title.textContent = opts.title || '安全验证';
            ui.desc.textContent = opts.description || '请完成人机验证后继续操作';
            ui.overlay.classList.add('is-open');
            ui.overlay.setAttribute('aria-hidden', 'false');
            document.documentElement.classList.add('cb-vf-open');
            document.addEventListener('keydown', request.onKeydown, true);
            renderProvider(request);
            window.setTimeout(function () {
                if (activeRequest === request) {
                    ui.closeBtn.focus();
                }
            }, 0);
        });
    }

    const api = {
        isEnabled: isEnabled,
        open: open
    };

    verify.widget = api;
    window.KD.CBVerify = api;
})(window, document);
