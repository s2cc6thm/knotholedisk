(function (window, document) {
    'use strict';

    var config = window.CB_VERIFY || {};
    var scriptPromises = {};
    var modal = null;
    var eventsBound = false;
    var activeRequest = null;

    var PROVIDERS = {
        turnstile: {
            url: 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
            selector: 'script[data-cb-turnstile-script]',
            attribute: 'data-cb-turnstile-script',
            ready: function () {
                return !!(window.turnstile && typeof window.turnstile.render === 'function');
            }
        },
        geetest: {
            url: 'https://static.geetest.com/v4/gt4.js',
            selector: 'script[data-cb-geetest-script]',
            attribute: 'data-cb-geetest-script',
            ready: function () {
                return typeof window.initGeetest4 === 'function';
            }
        },
        dingxiang: {
            url: 'https://cdn.dingxiang-inc.com/ctu-group/captcha-ui/v5/index.js',
            selector: 'script[data-cb-dingxiang-script]',
            attribute: 'data-cb-dingxiang-script',
            scriptId: 'dx-captcha-script',
            crossOrigin: 'anonymous',
            ready: function () {
                return !!(window._dx && typeof window._dx.Captcha === 'function');
            }
        }
    };

    function isEnabled() {
        return !!(config.enabled && config.provider && PROVIDERS[config.provider]);
    }

    function loadScript(provider) {
        var meta = PROVIDERS[provider];
        if (!meta) {
            return Promise.reject(new Error('provider unavailable'));
        }
        if (meta.ready()) {
            return Promise.resolve();
        }
        if (scriptPromises[provider]) {
            return scriptPromises[provider];
        }
        scriptPromises[provider] = new Promise(function (resolve, reject) {
            var existing = document.querySelector(meta.selector);
            if (existing && existing.parentNode) {
                existing.parentNode.removeChild(existing);
            }
            var script = document.createElement('script');
            script.src = meta.url;
            script.async = true;
            script.defer = true;
            script.setAttribute(meta.attribute, '1');
            if (meta.scriptId) {
                script.id = meta.scriptId;
            }
            if (meta.crossOrigin) {
                script.setAttribute('crossorigin', meta.crossOrigin);
            }
            function cleanupScript() {
                delete scriptPromises[provider];
                if (script.parentNode) {
                    script.parentNode.removeChild(script);
                }
            }
            script.addEventListener('load', function () {
                if (meta.ready()) {
                    resolve();
                } else {
                    cleanupScript();
                    reject(new Error('provider unavailable'));
                }
            });
            script.addEventListener('error', function () {
                cleanupScript();
                reject(new Error('script load failed'));
            });
            (document.head || document.documentElement).appendChild(script);
        });
        return scriptPromises[provider];
    }

    function clearNode(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function createModal() {
        var overlay = document.createElement('div');
        overlay.className = 'cb-vf-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'cbVfTitle');
        overlay.setAttribute('aria-hidden', 'true');

        var dialog = document.createElement('div');
        dialog.className = 'cb-vf-dialog';
        dialog.setAttribute('role', 'document');

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'cb-vf-close';
        closeBtn.setAttribute('aria-label', '关闭验证');
        closeBtn.innerHTML = '&times;';

        var head = document.createElement('div');
        head.className = 'cb-vf-head';

        var icon = document.createElement('span');
        icon.className = 'cb-vf-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>';

        var headText = document.createElement('div');
        var title = document.createElement('h2');
        title.className = 'cb-vf-title';
        title.id = 'cbVfTitle';
        title.textContent = '安全验证';
        var desc = document.createElement('p');
        desc.className = 'cb-vf-desc';
        desc.textContent = '请完成人机验证后继续操作';
        headText.appendChild(title);
        headText.appendChild(desc);
        head.appendChild(icon);
        head.appendChild(headText);

        var widget = document.createElement('div');
        widget.className = 'cb-vf-widget';

        var status = document.createElement('div');
        status.className = 'cb-vf-status';
        status.hidden = true;

        var retry = document.createElement('button');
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
                if (e.target === modal.overlay) {
                    closeActive();
                }
            });
            modal.retry.addEventListener('click', function () {
                if (activeRequest) {
                    renderProvider(activeRequest);
                }
            });
        }
        return modal;
    }

    function setStatus(text, isError) {
        if (!modal) {
            return;
        }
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
        if (!request) {
            return;
        }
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
            clearNode(modal.widget);
        }
    }

    function finish(request, payload) {
        if (activeRequest !== request) {
            return;
        }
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
        if (activeRequest !== request) {
            return;
        }
        request.ready = true;
        if (request.loadTimer) {
            window.clearTimeout(request.loadTimer);
            request.loadTimer = null;
        }
        modal.overlay.classList.remove('is-loading');
        setStatus('', false);
    }

    function failProvider(request, message) {
        if (activeRequest !== request) {
            return;
        }
        clearProvider(request);
        modal.overlay.classList.remove('is-loading');
        setStatus(message || '验证失败，请重试', true);
    }

    function renderTurnstile(request, container, ready, success, fail) {
        var widgetId = window.turnstile.render(container, {
            sitekey: config.sitekey,
            action: request.action || '',
            theme: document.documentElement.classList.contains('cb-dark') ? 'dark' : 'auto',
            language: 'zh-cn',
            callback: function (token) {
                if (activeRequest === request) {
                    success({ provider: 'turnstile', token: token });
                }
            },
            'error-callback': function () {
                if (activeRequest === request) {
                    fail('验证组件出错，请重新加载后再试');
                }
            },
            'expired-callback': function () {
                if (activeRequest === request) {
                    fail('验证已过期，请重新完成验证');
                }
            },
            'timeout-callback': function () {
                if (activeRequest === request) {
                    fail('验证超时，请重新完成验证');
                }
            }
        });
        request.cleanup = function () {
            if (widgetId !== null && window.turnstile && typeof window.turnstile.remove === 'function') {
                try {
                    window.turnstile.remove(widgetId);
                } catch (e) {}
            }
        };
        ready();
    }

    function renderGeetest(request, container, ready, success, fail) {
        var holder = document.createElement('div');
        holder.className = 'cb-vf-provider';
        container.appendChild(holder);
        var destroyed = false;
        window.initGeetest4({
            captchaId: config.captcha_id,
            product: 'float',
            language: 'zho'
        }, function (captchaObj) {
            if (activeRequest !== request || destroyed) {
                try {
                    if (captchaObj && typeof captchaObj.destroy === 'function') {
                        captchaObj.destroy();
                    }
                } catch (e) {}
                return;
            }
            var instance = captchaObj;
            request.cleanup = function () {
                destroyed = true;
                try {
                    if (instance && typeof instance.destroy === 'function') {
                        instance.destroy();
                    }
                } catch (e) {}
                clearNode(holder);
            };
            if (typeof instance.onReady === 'function') {
                instance.onReady(function () {
                    if (activeRequest === request) {
                        ready();
                    }
                });
            }
            window.setTimeout(function () {
                if (activeRequest === request && !request.ready) {
                    ready();
                }
            }, 1500);
            if (typeof instance.onSuccess === 'function') {
                instance.onSuccess(function () {
                    if (activeRequest !== request) {
                        return;
                    }
                    var result = typeof instance.getValidate === 'function' ? instance.getValidate() : null;
                    if (!result || !result.lot_number || !result.captcha_output || !result.pass_token || !result.gen_time) {
                        fail('验证结果异常，请重试');
                        return;
                    }
                    success({
                        provider: 'geetest',
                        lot_number: result.lot_number,
                        captcha_output: result.captcha_output,
                        pass_token: result.pass_token,
                        gen_time: result.gen_time
                    });
                });
            }
            if (typeof instance.onError === 'function') {
                instance.onError(function () {
                    if (activeRequest === request) {
                        fail('验证组件出错，请重新加载后再试');
                    }
                });
            }
            if (typeof instance.appendTo === 'function') {
                instance.appendTo(holder);
            }
        });
    }

    function renderDingxiang(request, container, ready, success, fail) {
        var holder = document.createElement('div');
        holder.className = 'cb-vf-provider';
        container.appendChild(holder);
        var instance = window._dx.Captcha(holder, {
            appId: config.app_id,
            apiServer: config.api_server || 'https://cap.dingxiang-inc.com',
            width: 330,
            language: 'cn',
            success: function (token) {
                if (activeRequest !== request) {
                    return;
                }
                var value = String(token || '');
                if (value === '') {
                    fail('验证结果异常，请重试');
                    return;
                }
                if (value.indexOf('sl') === 0) {
                    fail('验证服务连接异常，请检查网络后重试');
                    return;
                }
                success({ provider: 'dingxiang', token: value });
            },
            fail: function (message) {
                if (activeRequest === request) {
                    fail(typeof message === 'string' && message ? message : '验证失败，请重试');
                }
            }
        });
        request.cleanup = function () {
            try {
                if (instance && typeof instance.hide === 'function') {
                    instance.hide();
                }
            } catch (e) {}
            clearNode(holder);
        };
        if (instance && typeof instance.on === 'function') {
            instance.on('ready', function () {
                if (activeRequest === request) {
                    ready();
                }
            });
            instance.on('loadFail', function () {
                if (activeRequest === request) {
                    fail('验证组件加载失败，请重新加载后再试');
                }
            });
        }
        window.setTimeout(function () {
            if (activeRequest === request && !request.ready) {
                ready();
            }
        }, 300);
    }

    function renderProvider(request) {
        var ui = ensureModal();
        clearProvider(request);
        request.ready = false;
        setStatus('正在加载验证组件...', false);
        ui.overlay.classList.add('is-loading');
        request.loadTimer = window.setTimeout(function () {
            if (activeRequest === request && !request.ready) {
                failProvider(request, '验证组件加载超时，请检查网络后重试');
            }
        }, 15000);
        loadScript(config.provider).then(function () {
            if (activeRequest !== request) {
                return;
            }
            var ready = function () {
                markReady(request);
            };
            var success = function (payload) {
                finish(request, payload);
            };
            var fail = function (message) {
                failProvider(request, message);
            };
            try {
                if (config.provider === 'turnstile') {
                    renderTurnstile(request, ui.widget, ready, success, fail);
                } else if (config.provider === 'geetest') {
                    renderGeetest(request, ui.widget, ready, success, fail);
                } else if (config.provider === 'dingxiang') {
                    renderDingxiang(request, ui.widget, ready, success, fail);
                }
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
        options = options || {};
        if (!isEnabled()) {
            return Promise.resolve(null);
        }
        closeActive();
        var ui = ensureModal();
        return new Promise(function (resolve) {
            var request = {
                resolve: resolve,
                action: options.action || '',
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
            ui.title.textContent = options.title || '安全验证';
            ui.desc.textContent = options.description || '请完成人机验证后继续操作';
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

    window.CBVerify = {
        isEnabled: isEnabled,
        open: open
    };
})(window, document);
