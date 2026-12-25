(function() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta) return;
    var token = meta.getAttribute('content') || '';
    if (!token) return;

    function isSameOrigin(url) {
        if (!url) return true;
        try {
            var parsed = new URL(url, window.location.href);
            return parsed.origin === window.location.origin;
        } catch (e) {
            return true;
        }
    }

    function isSafeMethod(method) {
        return /^(GET|HEAD|OPTIONS|TRACE)$/i.test(method || 'GET');
    }

    if (window.jQuery) {
        window.jQuery.ajaxPrefilter(function(options, originalOptions, jqXHR) {
            var method = (options.type || options.method || 'GET').toUpperCase();
            if (!isSafeMethod(method) && isSameOrigin(options.url)) {
                jqXHR.setRequestHeader('X-CSRF-Token', token);
            }
        });
    }

    if (typeof window.fetch === 'function') {
        var nativeFetch = window.fetch.bind(window);
        window.fetch = function(input, init) {
            var url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
            var method = (init && init.method) || (input && input.method) || 'GET';
            if (!isSafeMethod(method) && isSameOrigin(url)) {
                var nextInit = init ? Object.assign({}, init) : {};
                var headers = new Headers(nextInit.headers || (input && input.headers) || {});
                if (!headers.has('X-CSRF-Token')) {
                    headers.set('X-CSRF-Token', token);
                }
                nextInit.headers = headers;
                return nativeFetch(input, nextInit);
            }
            return nativeFetch(input, init);
        };
    }
})();
