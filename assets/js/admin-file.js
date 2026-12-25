const adminFileCsrf = window.ADMIN_FILE_CSRF;

document.getElementById('selectAll').addEventListener('change', function() {
    var checkboxes = document.querySelectorAll('input[name="ids[]"]');
    checkboxes.forEach(function(cb) {
        cb.checked = this.checked;
    }, this);
    updateSelectedCount();
});


document.querySelectorAll('input[name="ids[]"]').forEach(function(cb) {
    cb.addEventListener('change', updateSelectedCount);
});


function updateSelectedCount() {
    var count = document.querySelectorAll('input[name="ids[]"]:checked').length;
    document.getElementById('selectedCount').textContent = count;
}


function getSelectedIds() {
    var ids = [];
    document.querySelectorAll('input[name="ids[]"]:checked').forEach(function(cb) {
        ids.push(cb.value);
    });
    return ids;
}


function batchAction(action) {
    var ids = getSelectedIds();
    if(ids.length === 0) {
        alert('请选择要操作的文件');
        return;
    }

    var msg = '';
    if(action === 'del') msg = '确定要删除选中的 ' + ids.length + ' 个文件吗？';
    else if(action === 'ban') msg = '确定要屏蔽选中的 ' + ids.length + ' 个文件吗？';
    else if(action === 'unban') msg = '确定要解除屏蔽选中的 ' + ids.length + ' 个文件吗？';

    if(!confirm(msg)) return;

    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {ids: ids, do: action, csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '操作失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function delFile(hash) {
    if(!confirm('确定要删除该文件吗？')) return;
    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {hash: hash, do: 'del', csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '删除失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function banFile(hash) {
    if(!confirm('确定要屏蔽该文件吗？')) return;
    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {hash: hash, do: 'ban', csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '屏蔽失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function unbanFile(hash) {
    if(!confirm('确定要解除屏蔽该文件吗？')) return;
    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {hash: hash, do: 'unban', csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '解除屏蔽失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}
