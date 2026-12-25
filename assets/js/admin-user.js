(function (window, document, $) {
    'use strict';
    const ADMIN_USER_CSRF = window.ADMIN_USER_CSRF;
    function updateSelectedCount() {
        const count = document.querySelectorAll('input[name="ids[]"]:checked').length;
        document.getElementById('selectedCount').textContent = count;
    }
    function getSelectedIds() {
        const ids = [];
        document.querySelectorAll('input[name="ids[]"]:checked').forEach(function (cb) {
            ids.push(cb.value);
        });
        return ids;
    }
    function postUserAction(data, failPrefix) {
        $.ajax({
            url: './user.php',
            type: 'POST',
            data: data,
            dataType: 'json',
            success: function (res) {
                if (res.code === 0) {
                    alert(res.msg);
                    location.reload();
                } else {
                    alert(failPrefix + (res.msg || '未知错误'));
                }
            },
            error: function (xhr, status, error) {
                alert('请求失败：' + error);
            }
        });
    }
    function batchAction(action) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            alert('请选择要操作的用户');
            return;
        }
        let msg = '';
        if (action === 'del') msg = '确定要删除选中的 ' + ids.length + ' 个用户吗？此操作不可恢复！';
        else if (action === 'ban') msg = '确定要封禁选中的 ' + ids.length + ' 个用户吗？';
        else if (action === 'unban') msg = '确定要解封选中的 ' + ids.length + ' 个用户吗？';
        if (!confirm(msg)) return;
        postUserAction({ ids: ids, do: action, csrf_token: ADMIN_USER_CSRF }, '操作失败：');
    }
    function delUser(uid) {
        if (!confirm('确定要删除该用户吗？此操作不可恢复！')) return;
        postUserAction({ do: 'del', uid: uid, csrf_token: ADMIN_USER_CSRF }, '删除失败：');
    }
    function banUser(uid) {
        if (!confirm('确定要封禁该用户吗？')) return;
        postUserAction({ do: 'ban', uid: uid, csrf_token: ADMIN_USER_CSRF }, '封禁失败：');
    }
    function unbanUser(uid) {
        if (!confirm('确定要解封该用户吗？')) return;
        postUserAction({ do: 'unban', uid: uid, csrf_token: ADMIN_USER_CSRF }, '解封失败：');
    }
    document.getElementById('selectAll').addEventListener('change', function () {
        const checkboxes = document.querySelectorAll('input[name="ids[]"]');
        checkboxes.forEach(function (cb) {
            cb.checked = this.checked;
        }, this);
        updateSelectedCount();
    });
    document.querySelectorAll('input[name="ids[]"]').forEach(function (cb) {
        cb.addEventListener('change', updateSelectedCount);
    });
    window.updateSelectedCount = updateSelectedCount;
    window.getSelectedIds = getSelectedIds;
    window.batchAction = batchAction;
    window.delUser = delUser;
    window.banUser = banUser;
    window.unbanUser = unbanUser;
})(window, document, window.jQuery);
