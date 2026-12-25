/* 全局前端公共工具命名空间（window.KD）与自动 CSRF Token 注入器 */
(function (window, document) {
    'use strict';

    const KD = window.KD || {};

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function escapeAttr(value) {
        return escapeHtml(value).replace(/`/g, '&#96;');
    }

    function notify(icon, message, options, callback) {
        let opts = options;
        let done = callback;
        if (typeof options === 'function') {
            done = options;
            opts = {};
        }
        if (window.layer && typeof window.layer.msg === 'function') {
            const config = Object.assign({ icon: icon }, opts || {});
            return done ? window.layer.msg(message, config, done) : window.layer.msg(message, config);
        }
        if (typeof done === 'function') {
            done();
        }
        return null;
    }

    function notifySuccess(message, options, callback) {
        return notify(1, message, options, callback);
    }

    function notifyError(message, options, callback) {
        return notify(2, message, options, callback);
    }

    function createEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) {
            el.className = className;
        }
        if (typeof text === 'string') {
            el.textContent = text;
        }
        return el;
    }

    function clearNode(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function postJson(url, data) {
        return window.jQuery.ajax({
            type: 'POST',
            url: url,
            data: data,
            dataType: 'json'
        });
    }

    function getJson(url, data) {
        return window.jQuery.ajax({
            type: 'GET',
            url: url,
            data: data,
            dataType: 'json'
        });
    }

    KD.escapeHtml = KD.escapeHtml || escapeHtml;
    KD.escapeAttr = KD.escapeAttr || escapeAttr;
    KD.notifySuccess = KD.notifySuccess || notifySuccess;
    KD.notifyError = KD.notifyError || notifyError;
    KD.createEl = KD.createEl || createEl;
    KD.clearNode = KD.clearNode || clearNode;
    KD.postJson = KD.postJson || postJson;
    KD.getJson = KD.getJson || getJson;
    window.KD = KD;

    function isSameOrigin(url) {
        if (!url) return true;
        try {
            const parsed = new URL(url, window.location.href);
            return parsed.origin === window.location.origin;
        } catch (e) {
            return true;
        }
    }

    function isSafeMethod(method) {
        return /^(GET|HEAD|OPTIONS|TRACE)$/i.test(method || 'GET');
    }

    function setupCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (!meta) return;
        const token = meta.getAttribute('content') || '';
        if (!token) return;

        if (window.jQuery) {
            window.jQuery.ajaxPrefilter(function (options, originalOptions, jqXHR) {
                const method = (options.type || options.method || 'GET').toUpperCase();
                if (!isSafeMethod(method) && isSameOrigin(options.url)) {
                    jqXHR.setRequestHeader('X-CSRF-Token', token);
                }
            });
        }

        if (typeof window.fetch === 'function') {
            const nativeFetch = window.fetch.bind(window);
            window.fetch = function (input, init) {
                const url = typeof input === 'string'
                    ? input
                    : (input && input.url ? input.url : '');
                const method = (init && init.method) || (input && input.method) || 'GET';
                if (!isSafeMethod(method) && isSameOrigin(url)) {
                    const nextInit = init ? Object.assign({}, init) : {};
                    const headers = new Headers(nextInit.headers || (input && input.headers) || {});
                    if (!headers.has('X-CSRF-Token')) {
                        headers.set('X-CSRF-Token', token);
                    }
                    nextInit.headers = headers;
                    return nativeFetch(input, nextInit);
                }
                return nativeFetch(input, init);
            };
        }
    }

    setupCsrf();
})(window, document);
