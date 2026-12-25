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
        alert('请选择要操作的封禁记录');
        return;
    }
    
    if(!confirm('确定要删除选中的 ' + ids.length + ' 条封禁记录吗？')) return;
    
    $.post('./ipban.php', {ids: ids, do: action, csrf_token: document.querySelector('#addForm [name="csrf_token"]').value}, function(data) {
        if(data.code === 0) {
            alert(data.msg);
            location.reload();
        } else {
            alert('操作失败');
        }
    }, 'json');
}


function delIpban(id) {
    if(!confirm('确定要删除该封禁记录吗？')) return;
    $.post('./ipban.php', {action: 'delete', id: id, csrf_token: document.querySelector('#addForm [name="csrf_token"]').value}, function(data) {
        if(data.code === 0) {
            alert(data.msg);
            location.reload();
        } else {
            alert('删除失败');
        }
    }, 'json');
}


function showAddModal() {
    document.getElementById('addModal').classList.add('show');
}


function closeAddModal() {
    document.getElementById('addModal').classList.remove('show');
}


function addIpban() {
    var form = document.getElementById('addForm');
    var formData = new FormData(form);
    
    var ip = formData.get('ip').trim();
    if(!ip) {
        alert('请输入IP地址');
        return;
    }
    

    var ipPattern = /^(\d{1,3}\.){3}\d{1,3}$/;
    if(!ipPattern.test(ip)) {
        alert('请输入有效的IPv4地址');
        return;
    }
    
    $.ajax({
        url: './ipban.php',
        type: 'POST',
        data: {
            action: 'add',
            ip: ip,
            expire: formData.get('expire'),
            remark: formData.get('remark'),
            csrf_token: formData.get('csrf_token')
        },
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                closeAddModal();
                location.reload();
            } else {
                alert(data.msg || '添加失败');
            }
        },
        error: function() {
            alert('网络错误，请重试');
        }
    });
}


document.getElementById('addModal').addEventListener('click', function(e) {
    if(e.target === this) {
        closeAddModal();
    }
});
