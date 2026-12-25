(function (window, document) {
    'use strict';

    window.KD = window.KD || {};

    const scriptPromises = {};

    const PROVIDERS = {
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

    function clearNode(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function isEnabled(config) {
        return !!(config && config.enabled && config.provider && PROVIDERS[config.provider]);
    }

    function loadScript(provider) {
        const meta = PROVIDERS[provider];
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
            const existing = document.querySelector(meta.selector);
            if (existing && existing.parentNode) {
                existing.parentNode.removeChild(existing);
            }
            const script = document.createElement('script');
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

    function renderTurnstile(ctx) {
        const widgetId = window.turnstile.render(ctx.container, {
            sitekey: ctx.config.sitekey,
            action: ctx.request.action || '',
            theme: document.documentElement.classList.contains('cb-dark') ? 'dark' : 'auto',
            language: 'zh-cn',
            callback: function (token) {
                if (ctx.isActive()) {
                    ctx.success({ provider: 'turnstile', token: token });
                }
            },
            'error-callback': function () {
                if (ctx.isActive()) {
                    ctx.fail('验证组件出错，请重新加载后再试');
                }
            },
            'expired-callback': function () {
                if (ctx.isActive()) {
                    ctx.fail('验证已过期，请重新完成验证');
                }
            },
            'timeout-callback': function () {
                if (ctx.isActive()) {
                    ctx.fail('验证超时，请重新完成验证');
                }
            }
        });
        ctx.request.cleanup = function () {
            if (widgetId !== null && window.turnstile && typeof window.turnstile.remove === 'function') {
                try {
                    window.turnstile.remove(widgetId);
                } catch (e) {}
            }
        };
        ctx.ready();
    }

    function renderGeetest(ctx) {
        const holder = document.createElement('div');
        holder.className = 'cb-vf-provider';
        ctx.container.appendChild(holder);
        let destroyed = false;
        window.initGeetest4({
            captchaId: ctx.config.captcha_id,
            product: 'float',
            language: 'zho'
        }, function (captchaObj) {
            if (!ctx.isActive() || destroyed) {
                try {
                    if (captchaObj && typeof captchaObj.destroy === 'function') {
                        captchaObj.destroy();
                    }
                } catch (e) {}
                return;
            }
            const instance = captchaObj;
            ctx.request.cleanup = function () {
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
                    if (ctx.isActive()) ctx.ready();
                });
            }
            window.setTimeout(function () {
                if (ctx.isActive() && !ctx.request.ready) ctx.ready();
            }, 1500);
            if (typeof instance.onSuccess === 'function') {
                instance.onSuccess(function () {
                    if (!ctx.isActive()) return;
                    const result = typeof instance.getValidate === 'function' ? instance.getValidate() : null;
                    if (!result || !result.lot_number || !result.captcha_output || !result.pass_token || !result.gen_time) {
                        ctx.fail('验证结果异常，请重试');
                        return;
                    }
                    ctx.success({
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
                    if (ctx.isActive()) ctx.fail('验证组件出错，请重新加载后再试');
                });
            }
            if (typeof instance.appendTo === 'function') {
                instance.appendTo(holder);
            }
        });
    }

    function renderDingxiang(ctx) {
        const holder = document.createElement('div');
        holder.className = 'cb-vf-provider';
        ctx.container.appendChild(holder);
        const instance = window._dx.Captcha(holder, {
            appId: ctx.config.app_id,
            apiServer: ctx.config.api_server || 'https://cap.dingxiang-inc.com',
            width: 330,
            language: 'cn',
            success: function (token) {
                if (!ctx.isActive()) return;
                const value = String(token || '');
                if (value === '') {
                    ctx.fail('验证结果异常，请重试');
                    return;
                }
                if (value.indexOf('sl') === 0) {
                    ctx.fail('验证服务连接异常，请检查网络后重试');
                    return;
                }
                ctx.success({ provider: 'dingxiang', token: value });
            },
            fail: function (message) {
                if (ctx.isActive()) {
                    ctx.fail(typeof message === 'string' && message ? message : '验证失败，请重试');
                }
            }
        });
        ctx.request.cleanup = function () {
            try {
                if (instance && typeof instance.hide === 'function') {
                    instance.hide();
                }
            } catch (e) {}
            clearNode(holder);
        };
        if (instance && typeof instance.on === 'function') {
            instance.on('ready', function () {
                if (ctx.isActive()) ctx.ready();
            });
            instance.on('loadFail', function () {
                if (ctx.isActive()) ctx.fail('验证组件加载失败，请重新加载后再试');
            });
        }
        window.setTimeout(function () {
            if (ctx.isActive() && !ctx.request.ready) ctx.ready();
        }, 300);
    }

    function render(provider, ctx) {
        if (provider === 'turnstile') renderTurnstile(ctx);
        else if (provider === 'geetest') renderGeetest(ctx);
        else if (provider === 'dingxiang') renderDingxiang(ctx);
    }

    window.KD.verify = {
        clearNode: clearNode,
        isEnabled: isEnabled,
        loadScript: loadScript,
        render: render
    };
})(window, document);
