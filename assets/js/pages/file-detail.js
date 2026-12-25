(function (window, document) {
    'use strict';

    if (typeof window.Clipboard === 'undefined' && typeof window.ClipboardJS !== 'undefined') {
        window.Clipboard = window.ClipboardJS;
    }

    function readConfig() {
        const node = document.getElementById('file-detail-config');
        if (!node) return {};
        try {
            return JSON.parse(node.textContent || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    function initQr(config) {
        const container = document.getElementById('qrcode');
        const QR = window.QRCode;
        if (!container || typeof QR === 'undefined' || typeof config.qrText !== 'string' || config.qrText === '') return;
        new QR(container, {
            text: config.qrText,
            width: 180,
            height: 180,
            correctLevel: QR.CorrectLevel.M
        });
    }

    function callGlobal(name, args) {
        const fn = window[name];
        if (typeof fn === 'function') fn.apply(window, args || []);
    }

    function bindActions() {
        document.addEventListener('click', function (event) {
            const target = event.target instanceof Element ? event.target.closest('[data-folder-nav]') : null;
            if (!target) return;
            const mode = target.getAttribute('data-folder-nav') || '';
            if (mode === 'parent') {
                callGlobal('loadSelectorFolder', [window.fsCurrentParentId || 0]);
            } else if (mode === 'root') {
                callGlobal('loadSelectorFolder', [0]);
            }
        });
        document.querySelectorAll('[data-file-rename]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('rename_file', [button.getAttribute('data-file-rename'), button.getAttribute('data-file-name') || '']);
            });
        });
        document.querySelectorAll('[data-file-move]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('move_file', [button.getAttribute('data-file-move')]);
            });
        });
        document.querySelectorAll('[data-file-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('copy_file', [button.getAttribute('data-file-copy')]);
            });
        });
        document.querySelectorAll('[data-file-toggle-hide]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('toggle_hide', [button.getAttribute('data-file-toggle-hide')]);
            });
        });
        document.querySelectorAll('[data-file-password]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('set_password', [button.getAttribute('data-file-password')]);
            });
        });
        document.querySelectorAll('[data-file-share]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('set_file_share', [button.getAttribute('data-file-share')]);
            });
        });
        document.querySelectorAll('[data-file-price]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('set_file_price');
            });
        });
        document.querySelectorAll('[data-file-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                callGlobal('delete_confirm');
            });
        });
        document.querySelectorAll('[data-file-share-settings]').forEach(function (element) {
            const open = function (event) {
                if (event.type === 'keydown') {
                    const key = event.key || '';
                    if (key !== 'Enter' && key !== ' ') return;
                    event.preventDefault();
                }
                callGlobal('open_share_settings_from_link', [element.getAttribute('data-file-share-settings')]);
            };
            element.addEventListener('click', open);
            element.addEventListener('keydown', open);
        });
    }

    function init() {
        const config = readConfig();
        if (typeof config.managerReturnUrl === 'string') {
            window.fileManagerReturnUrl = config.managerReturnUrl;
        }
        if (typeof config.payPrice === 'string') {
            window.FILE_PAY_PRICE = config.payPrice;
        }
        initQr(config);
        bindActions();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
