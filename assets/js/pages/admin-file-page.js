(function (window, document) {
    'use strict';

    function callGlobal(name, args) {
        const fn = window[name];
        if (typeof fn === 'function') fn.apply(window, args || []);
    }

    function bindActions() {
        document.querySelectorAll('[data-file-batch]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('batchAction', [button.getAttribute('data-file-batch') || '']);
            });
        });
        document.querySelectorAll('[data-file-ban]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('banFile', [button.getAttribute('data-file-ban') || '']);
            });
        });
        document.querySelectorAll('[data-file-unban]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('unbanFile', [button.getAttribute('data-file-unban') || '']);
            });
        });
        document.querySelectorAll('[data-file-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('delFile', [button.getAttribute('data-file-delete') || '']);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindActions);
    } else {
        bindActions();
    }
})(window, document);
