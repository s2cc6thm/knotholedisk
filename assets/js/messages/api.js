(function (window) {
    'use strict';

    const MU = window.MessageUtils = window.MessageUtils || {};

    function requestJson(url, options) {
        const opts = Object.assign({ credentials: 'same-origin' }, options || {});
        return fetch(url, opts).then(function (res) {
            return res.json();
        });
    }

    function messagesSignature(messages) {
        return (messages || []).map(function (item) {
            return item.id + ':' + item.role + ':' + item.content;
        }).join('\n');
    }

    function maxMessageId(messages) {
        let max = 0;
        (messages || []).forEach(function (item) {
            const id = parseInt(item.id, 10) || 0;
            if (id > max) {
                max = id;
            }
        });
        return max;
    }

    function createPoller(options) {
        let timer = null;

        function notify() {
            if (typeof options.onTimerChange === 'function') {
                options.onTimerChange(timer);
            }
        }

        function stop() {
            if (timer) {
                clearTimeout(timer);
                timer = null;
            }
            notify();
        }

        function schedule() {
            stop();
            timer = setTimeout(function () {
                timer = null;
                notify();
                if (typeof options.shouldStop === 'function' && options.shouldStop()) {
                    return;
                }
                if (typeof options.shouldSkip === 'function' && options.shouldSkip()) {
                    schedule();
                    return;
                }
                Promise.resolve()
                    .then(options.run)
                    .then(function (keepGoing) {
                        if (keepGoing === false) {
                            return;
                        }
                        schedule();
                    }, function (error) {
                        if (typeof options.rescheduleOnError === 'function' && !options.rescheduleOnError(error)) {
                            return;
                        }
                        schedule();
                    });
            }, options.intervalMs);
            notify();
        }

        return {
            schedule: schedule,
            stop: stop
        };
    }

    MU.api = {
        requestJson: requestJson,
        messagesSignature: messagesSignature,
        maxMessageId: maxMessageId,
        createPoller: createPoller
    };
})(window);
