(function (window, document) {
    'use strict';
    const node = document.getElementById('admin-alert-data');
    if (!node) return;
    let data = {};
    try {
        data = JSON.parse(node.textContent || '{}');
    } catch (e) {
        data = {};
    }
    window.alert(data.message || '');
    if (data.back) {
        window.history.back();
        return;
    }
    if (data.redirect) {
        window.location.href = data.redirect;
    }
})(window, document);
