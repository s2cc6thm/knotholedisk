(function (window, document) {
    'use strict';

    function getActions() {
        const KD = window.KD || {};
        return KD.admin && KD.admin.file ? KD.admin.file : null;
    }

    function bindActions() {
        const actions = getActions();
        if (!actions) {
            return;
        }
        document.querySelectorAll('[data-file-batch]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.batchAction(button.getAttribute('data-file-batch') || '');
            });
        });
        document.querySelectorAll('[data-file-ban]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.banFile(button.getAttribute('data-file-ban') || '');
            });
        });
        document.querySelectorAll('[data-file-unban]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.unbanFile(button.getAttribute('data-file-unban') || '');
            });
        });
        document.querySelectorAll('[data-file-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.delFile(button.getAttribute('data-file-delete') || '');
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindActions);
    } else {
        bindActions();
    }
})(window, document);
