(function (window, document) {
    'use strict';

    if (typeof window.Clipboard === 'undefined' && typeof window.ClipboardJS !== 'undefined') {
        window.Clipboard = window.ClipboardJS;
    }

    function readConfig() {
        const node = document.getElementById('file-detail-config');
        if (!node) {
            return {};
        }
        try {
            return JSON.parse(node.textContent || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    function initQr(config) {
        const container = document.getElementById('qrcode');
        const QR = window.QRCode;
        if (!container || typeof QR === 'undefined' || typeof config.qrText !== 'string' || config.qrText === '') {
            return;
        }
        new QR(container, {
            text: config.qrText,
            width: 180,
            height: 180,
            correctLevel: QR.CorrectLevel.M
        });
    }

    function fileApi() {
        const KD = window.KD || {};
        return KD.file || null;
    }

    function bindActions() {
        const api = fileApi();
        if (!api) {
            return;
        }
        document.querySelectorAll('[data-file-rename]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.renameFile(button.getAttribute('data-file-rename'), button.getAttribute('data-file-name') || '');
            });
        });
        document.querySelectorAll('[data-file-move]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.moveFile(button.getAttribute('data-file-move'));
            });
        });
        document.querySelectorAll('[data-file-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.copyFile(button.getAttribute('data-file-copy'));
            });
        });
        document.querySelectorAll('[data-file-toggle-hide]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.toggleHide(button.getAttribute('data-file-toggle-hide'));
            });
        });
        document.querySelectorAll('[data-file-password]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.setPassword(button.getAttribute('data-file-password'));
            });
        });
        document.querySelectorAll('[data-file-share]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.setFileShare(button.getAttribute('data-file-share'));
            });
        });
        document.querySelectorAll('[data-file-price]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.setFilePrice();
            });
        });
        document.querySelectorAll('[data-file-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.deleteConfirm();
            });
        });
        document.querySelectorAll('[data-file-share-settings]').forEach(function (element) {
            const open = function (event) {
                if (event.type === 'keydown') {
                    const key = event.key || '';
                    if (key !== 'Enter' && key !== ' ') {
                        return;
                    }
                    event.preventDefault();
                }
                api.openShareSettings(element.getAttribute('data-file-share-settings'));
            };
            element.addEventListener('click', open);
            element.addEventListener('keydown', open);
        });
    }

    function init() {
        const config = readConfig();
        initQr(config);
        bindActions();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
