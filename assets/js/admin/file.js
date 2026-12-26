(function (window, document, $) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const adminFileCsrf = window.ADMIN_FILE_CSRF;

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

    function handleFileResponse(data, fallbackMessage) {
        if (Number(data.code) === 0) {
            window.alert(data.msg);
            window.location.reload();
            return;
        }
        window.alert(data.msg || fallbackMessage);
    }

    function postFileAction(data, fallbackMessage) {
        $.ajax({
            url: './file.php',
            type: 'POST',
            data: data,
            dataType: 'json',
            success: function (res) {
                handleFileResponse(res, fallbackMessage);
            },
            error: function (xhr, status, error) {
                window.alert('请求失败：' + error);
            }
        });
    }

    function batchAction(action) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            window.alert('请选择要操作的文件');
            return;
        }
        let message = '';
        if (action === 'del') {
            message = '确定要删除选中的 ' + ids.length + ' 个文件吗？';
        } else if (action === 'ban') {
            message = '确定要屏蔽选中的 ' + ids.length + ' 个文件吗？';
        } else if (action === 'unban') {
            message = '确定要解除屏蔽选中的 ' + ids.length + ' 个文件吗？';
        }
        if (!message || !window.confirm(message)) {
            return;
        }
        postFileAction({ ids: ids, do: action, csrf_token: adminFileCsrf }, '操作失败');
    }

    function delFile(hash) {
        if (!window.confirm('确定要删除该文件吗？')) {
            return;
        }
        postFileAction({ hash: hash, do: 'del', csrf_token: adminFileCsrf }, '删除失败');
    }

    function banFile(hash) {
        if (!window.confirm('确定要屏蔽该文件吗？')) {
            return;
        }
        postFileAction({ hash: hash, do: 'ban', csrf_token: adminFileCsrf }, '屏蔽失败');
    }

    function unbanFile(hash) {
        if (!window.confirm('确定要解除屏蔽该文件吗？')) {
            return;
        }
        postFileAction({ hash: hash, do: 'unban', csrf_token: adminFileCsrf }, '解除屏蔽失败');
    }

    function bindSelection() {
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
    }

    bindSelection();

    KD.admin = KD.admin || {};
    KD.admin.file = {
        updateSelectedCount: updateSelectedCount,
        getSelectedIds: getSelectedIds,
        batchAction: batchAction,
        delFile: delFile,
        banFile: banFile,
        unbanFile: unbanFile
    };
})(window, document, window.jQuery);

(function (window, document) {
    'use strict';

    function getActions() {
        const KD = window.KD || {};
        return KD.admin && KD.admin.file ? KD.admin.file : null;
    }

    function bindActions() {
        const actions = getActions();
        if (!actions) {
            return;
        }
        document.querySelectorAll('[data-file-batch]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.batchAction(button.getAttribute('data-file-batch') || '');
            });
        });
        document.querySelectorAll('[data-file-ban]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.banFile(button.getAttribute('data-file-ban') || '');
            });
        });
        document.querySelectorAll('[data-file-unban]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.unbanFile(button.getAttribute('data-file-unban') || '');
            });
        });
        document.querySelectorAll('[data-file-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                actions.delFile(button.getAttribute('data-file-delete') || '');
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindActions);
    } else {
        bindActions();
    }
})(window, document);
