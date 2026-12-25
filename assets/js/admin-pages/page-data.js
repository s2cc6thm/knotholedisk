(function (window, document) {
    'use strict';
    const nodes = document.querySelectorAll('script[type="application/json"][data-global]');
    Array.prototype.forEach.call(nodes, function (node) {
        const name = node.getAttribute('data-global');
        if (!name) return;
        try {
            window[name] = JSON.parse(node.textContent || 'null');
        } catch (e) {
            window[name] = null;
        }
    });
})(window, document);
