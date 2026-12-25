(function (window, document, $) {
    'use strict';
    const adminFileCsrf = window.ADMIN_FILE_CSRF;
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
    function handleFileResponse(data, fallbackMessage) {
        if (data.code === 0) {
            alert(data.msg);
            window.location.reload();
        } else {
            alert(data.msg || fallbackMessage);
        }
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
                alert('请求失败：' + error);
            }
        });
    }
    function batchAction(action) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            alert('请选择要操作的文件');
            return;
        }
        let msg = '';
        if (action === 'del') msg = '确定要删除选中的 ' + ids.length + ' 个文件吗？';
        else if (action === 'ban') msg = '确定要屏蔽选中的 ' + ids.length + ' 个文件吗？';
        else if (action === 'unban') msg = '确定要解除屏蔽选中的 ' + ids.length + ' 个文件吗？';
        if (!confirm(msg)) return;
        postFileAction({ ids: ids, do: action, csrf_token: adminFileCsrf }, '操作失败');
    }
    function delFile(hash) {
        if (!confirm('确定要删除该文件吗？')) return;
        postFileAction({ hash: hash, do: 'del', csrf_token: adminFileCsrf }, '删除失败');
    }
    function banFile(hash) {
        if (!confirm('确定要屏蔽该文件吗？')) return;
        postFileAction({ hash: hash, do: 'ban', csrf_token: adminFileCsrf }, '屏蔽失败');
    }
    function unbanFile(hash) {
        if (!confirm('确定要解除屏蔽该文件吗？')) return;
        postFileAction({ hash: hash, do: 'unban', csrf_token: adminFileCsrf }, '解除屏蔽失败');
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
    window.delFile = delFile;
    window.banFile = banFile;
    window.unbanFile = unbanFile;
})(window, document, window.jQuery);
