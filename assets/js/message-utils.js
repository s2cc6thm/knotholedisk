(function (window, document) {
    'use strict';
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
    function requestJson(url, options) {
        const opts = Object.assign({ credentials: 'same-origin' }, options || {});
        return fetch(url, opts).then(function (res) {
            return res.json();
        });
    }
    function createAvatarImage(avatarUrl, fallbackUrl) {
        const img = document.createElement('img');
        img.alt = '';
        img.src = avatarUrl || fallbackUrl;
        img.onerror = function () {
            if (img.getAttribute('data-fallback') !== '1') {
                img.setAttribute('data-fallback', '1');
                img.src = fallbackUrl;
                return;
            }
            img.remove();
        };
        return img;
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
    window.MessageUtils = {
        createEl: createEl,
        clearNode: clearNode,
        requestJson: requestJson,
        createAvatarImage: createAvatarImage,
        messagesSignature: messagesSignature,
        maxMessageId: maxMessageId
    };
})(window, document);
