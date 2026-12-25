var ADMIN_USER_CSRF = window.ADMIN_USER_CSRF;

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
        alert('请选择要操作的用户');
        return;
    }

    var msg = '';
    if(action === 'del') msg = '确定要删除选中的 ' + ids.length + ' 个用户吗？此操作不可恢复！';
    else if(action === 'ban') msg = '确定要封禁选中的 ' + ids.length + ' 个用户吗？';
    else if(action === 'unban') msg = '确定要解封选中的 ' + ids.length + ' 个用户吗？';

    if(!confirm(msg)) return;

    $.ajax({
        url: './user.php',
        type: 'POST',
        data: {ids: ids, do: action, csrf_token: ADMIN_USER_CSRF},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                location.reload();
            } else {
                alert('操作失败：' + (data.msg || '未知错误'));
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function delUser(uid) {
    if(!confirm('确定要删除该用户吗？此操作不可恢复！')) return;
    $.ajax({
        url: './user.php',
        type: 'POST',
        data: {do: 'del', uid: uid, csrf_token: ADMIN_USER_CSRF},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                location.reload();
            } else {
                alert('删除失败：' + (data.msg || '未知错误'));
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function banUser(uid) {
    if(!confirm('确定要封禁该用户吗？')) return;
    $.ajax({
        url: './user.php',
        type: 'POST',
        data: {do: 'ban', uid: uid, csrf_token: ADMIN_USER_CSRF},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                location.reload();
            } else {
                alert('封禁失败：' + (data.msg || '未知错误'));
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function unbanUser(uid) {
    if(!confirm('确定要解封该用户吗？')) return;
    $.ajax({
        url: './user.php',
        type: 'POST',
        data: {do: 'unban', uid: uid, csrf_token: ADMIN_USER_CSRF},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                location.reload();
            } else {
                alert('解封失败：' + (data.msg || '未知错误'));
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}
