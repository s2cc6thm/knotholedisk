(function (window, document, $) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const adminUserCsrf = window.ADMIN_USER_CSRF;

    function updateSelectedCount() {
        const count = document.querySelectorAll('input[name="ids[]"]:checked').length;
        const el = document.getElementById('selectedCount');
        if (el) {
            el.textContent = String(count);
        }
    }

    function getSelectedIds() {
        const ids = [];
        document.querySelectorAll('input[name="ids[]"]:checked').forEach(function (checkbox) {
            ids.push(checkbox.value);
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
                if (Number(res.code) === 0) {
                    window.alert(res.msg);
                    window.location.reload();
                    return;
                }
                window.alert(failPrefix + (res.msg || '未知错误'));
            },
            error: function (xhr, status, error) {
                window.alert('请求失败：' + error);
            }
        });
    }

    function batchAction(action) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            window.alert('请选择要操作的用户');
            return;
        }
        let message = '';
        if (action === 'del') {
            message = '确定要删除选中的 ' + ids.length + ' 个用户吗？此操作不可恢复！';
        } else if (action === 'ban') {
            message = '确定要封禁选中的 ' + ids.length + ' 个用户吗？';
        } else if (action === 'unban') {
            message = '确定要解封选中的 ' + ids.length + ' 个用户吗？';
        }
        if (!message || !window.confirm(message)) {
            return;
        }
        postUserAction({ ids: ids, do: action, csrf_token: adminUserCsrf }, '操作失败：');
    }

    function delUser(uid) {
        if (!window.confirm('确定要删除该用户吗？此操作不可恢复！')) {
            return;
        }
        $.ajax({
            url: './ajax.php?act=delete_user',
            type: 'POST',
            data: { uid: uid, csrf_token: adminUserCsrf },
            dataType: 'json',
            success: function (res) {
                if (Number(res.code) === 0) {
                    window.alert(res.msg);
                    window.location.reload();
                    return;
                }
                window.alert('删除失败：' + (res.msg || '未知错误'));
            },
            error: function (xhr, status, error) {
                window.alert('请求失败：' + error);
            }
        });
    }

    function banUser(uid) {
        if (!window.confirm('确定要封禁该用户吗？')) {
            return;
        }
        postUserAction({ do: 'ban', uid: uid, csrf_token: adminUserCsrf }, '封禁失败：');
    }

    function unbanUser(uid) {
        if (!window.confirm('确定要解封该用户吗？')) {
            return;
        }
        postUserAction({ do: 'unban', uid: uid, csrf_token: adminUserCsrf }, '解封失败：');
    }

    function bindEvents() {
        const selectAll = document.getElementById('selectAll');
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                document.querySelectorAll('input[name="ids[]"]').forEach(function (checkbox) {
                    checkbox.checked = selectAll.checked;
                });
                updateSelectedCount();
            });
        }
        document.querySelectorAll('input[name="ids[]"]').forEach(function (checkbox) {
            checkbox.addEventListener('change', updateSelectedCount);
        });
        document.addEventListener('click', function (event) {
            const target = event.target instanceof Element ? event.target : null;
            if (!target) {
                return;
            }
            const batchBtn = target.closest('[data-user-batch]');
            if (batchBtn) {
                batchAction(batchBtn.getAttribute('data-user-batch') || '');
                return;
            }
            const actionBtn = target.closest('[data-user-action]');
            if (!actionBtn) {
                return;
            }
            const action = actionBtn.getAttribute('data-user-action');
            const uid = actionBtn.getAttribute('data-uid') || '';
            if (action === 'ban') {
                banUser(uid);
            } else if (action === 'unban') {
                unbanUser(uid);
            } else if (action === 'del') {
                delUser(uid);
            }
        });
    }

    bindEvents();

    KD.admin = KD.admin || {};
    KD.admin.user = {
        updateSelectedCount: updateSelectedCount,
        getSelectedIds: getSelectedIds,
        batchAction: batchAction,
        delUser: delUser,
        banUser: banUser,
        unbanUser: unbanUser
    };
})(window, document, window.jQuery);
