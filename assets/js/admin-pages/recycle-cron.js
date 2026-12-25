(function (window, document) {
    'use strict';
    const input = document.getElementById('cronUrl');
    const btn = document.getElementById('copyCron');
    if (!input || !btn) return;
    input.addEventListener('click', function () {
        input.select();
    });
    btn.addEventListener('click', function () {
        const text = input.value;
        const done = function () {
            btn.innerHTML = '<i class="fa fa-check"></i> 已复制';
            setTimeout(function () { btn.innerHTML = '<i class="fa fa-clipboard"></i> 复制'; }, 1600);
        };
        const fallback = function () {
            input.removeAttribute('readonly');
            input.select();
            try { document.execCommand('copy'); done(); } catch (e) { input.setAttribute('readonly', 'readonly'); }
            input.setAttribute('readonly', 'readonly');
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, fallback);
        } else {
            fallback();
        }
    });
})(window, document);
