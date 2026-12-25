(function (window, document) {
    'use strict';
    function submitReject(form, reason) {
        const input = form.querySelector('input[name="reason"]');
        if (!input) return;
        input.value = reason;
        form.submit();
    }
    function openRejectDialog(button) {
        const form = button.closest('form');
        if (!form) return;
        const title = button.getAttribute('data-reject-title') || '填写不通过原因';
        const placeholder = button.getAttribute('data-reject-placeholder') || '请输入不通过原因';
        const confirmText = button.getAttribute('data-reject-confirm') || '确认';
        if (typeof window.layer === 'undefined' || typeof window.layer.open !== 'function') {
            let fallback = window.prompt(title, '');
            if (fallback === null) return;
            fallback = fallback.trim();
            if (!fallback) {
                window.alert('请填写原因');
                return;
            }
            submitReject(form, fallback);
            return;
        }
        const content = '<div class="admin-reject-dialog">' +
            '<div class="admin-reject-tip">' +
            '<i class="fa fa-info-circle" aria-hidden="true"></i>' +
            '<span class="admin-reject-tip-text"></span>' +
            '</div>' +
            '<div class="admin-reject-field">' +
            '<textarea class="admin-reject-textarea" maxlength="500"></textarea>' +
            '<div class="admin-reject-hint">' +
            '<span>必填 · 最多 500 字</span>' +
            '<b class="admin-reject-count">0/500</b>' +
            '</div>' +
            '</div>' +
            '</div>';
        const tip = button.getAttribute('data-reject-tip') || '原因会同步给用户，请尽量说明具体问题，便于对方修改后重新提交。';
        let fitDialog = null;
        window.layer.open({
            type: 1,
            title: title,
            area: '480px',
            skin: 'admin-reject-layer',
            shadeClose: false,
            resize: false,
            content: content,
            btn: [confirmText, '取消'],
            success: function (layero) {
                const textarea = layero[0].querySelector('.admin-reject-textarea');
                const count = layero[0].querySelector('.admin-reject-count');
                const tipText = layero[0].querySelector('.admin-reject-tip-text');
                if (tipText) tipText.textContent = tip;
                if (!textarea) return;
                textarea.placeholder = placeholder;
                fitDialog = function () {
                    const el = layero[0];
                    const viewport = document.documentElement.clientWidth || window.innerWidth;
                    const target = Math.min(480, viewport - 28);
                    el.style.width = target + 'px';
                    el.style.left = Math.max(14, Math.round((viewport - target) / 2)) + 'px';
                };
                fitDialog();
                window.addEventListener('resize', fitDialog);
                const updateCount = function () {
                    if (count) count.textContent = textarea.value.length + '/500';
                };
                textarea.addEventListener('input', updateCount);
                updateCount();
                window.setTimeout(function () {
                    textarea.focus();
                }, 30);
            },
            yes: function (index, layero) {
                const textarea = layero[0].querySelector('.admin-reject-textarea');
                if (!textarea) return;
                const reason = textarea.value.trim();
                if (!reason) {
                    window.layer.msg('请填写原因', { icon: 2 });
                    textarea.focus();
                    return;
                }
                window.layer.close(index);
                submitReject(form, reason);
            },
            end: function () {
                if (fitDialog) window.removeEventListener('resize', fitDialog);
            }
        });
    }
    document.addEventListener('click', function (event) {
        const button = event.target.closest('.js-admin-reject');
        if (!button) return;
        event.preventDefault();
        openRejectDialog(button);
    });
})(window, document);
