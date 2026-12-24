(function () {
    function submitReject(form, reason) {
        var input = form.querySelector('input[name="reason"]');
        if (!input) return;
        input.value = reason;
        form.submit();
    }

    function openRejectDialog(button) {
        var form = button.closest('form');
        if (!form) return;
        var title = button.getAttribute('data-reject-title') || '填写不通过原因';
        var placeholder = button.getAttribute('data-reject-placeholder') || '请输入不通过原因';
        var confirmText = button.getAttribute('data-reject-confirm') || '确认';

        if (typeof window.layer === 'undefined' || typeof window.layer.open !== 'function') {
            var fallback = window.prompt(title, '');
            if (fallback === null) return;
            fallback = fallback.trim();
            if (!fallback) {
                window.alert('请填写原因');
                return;
            }
            submitReject(form, fallback);
            return;
        }

        var content = '<div class="admin-reject-dialog"><div class="admin-reject-tip"><i class="fa fa-info-circle" aria-hidden="true"></i><span class="admin-reject-tip-text"></span></div><div class="admin-reject-field"><textarea class="admin-reject-textarea" maxlength="500"></textarea><div class="admin-reject-hint"><span>必填 · 最多 500 字</span><b class="admin-reject-count">0/500</b></div></div></div>';
        var tip = button.getAttribute('data-reject-tip') || '原因会同步给用户，请尽量说明具体问题，便于对方修改后重新提交。';
        var fitDialog = null;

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
                var textarea = layero[0].querySelector('.admin-reject-textarea');
                var count = layero[0].querySelector('.admin-reject-count');
                var tipText = layero[0].querySelector('.admin-reject-tip-text');
                if (tipText) tipText.textContent = tip;
                if (!textarea) return;
                textarea.placeholder = placeholder;
                fitDialog = function () {
                    var el = layero[0];
                    var viewport = document.documentElement.clientWidth || window.innerWidth;
                    var target = Math.min(480, viewport - 28);
                    el.style.width = target + 'px';
                    el.style.left = Math.max(14, Math.round((viewport - target) / 2)) + 'px';
                };
                fitDialog();
                window.addEventListener('resize', fitDialog);
                var updateCount = function () {
                    if (count) count.textContent = textarea.value.length + '/500';
                };
                textarea.addEventListener('input', updateCount);
                updateCount();
                window.setTimeout(function () {
                    textarea.focus();
                }, 30);
            },
            yes: function (index, layero) {
                var textarea = layero[0].querySelector('.admin-reject-textarea');
                if (!textarea) return;
                var reason = textarea.value.trim();
                if (!reason) {
                    window.layer.msg('请填写原因', {icon: 2});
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
        var button = event.target.closest('.js-admin-reject');
        if (!button) return;
        event.preventDefault();
        openRejectDialog(button);
    });
})();
