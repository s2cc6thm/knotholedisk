(function (window) {
    'use strict';
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta) return;
    const token = meta.getAttribute('content') || '';
    if (!token) return;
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
            const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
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
})(window);
