(function (window, document, $) {
    'use strict';
    function deleteAnnouncement(id) {
        if (confirm('确定要删除这条公告吗？')) {
            $.ajax({
                type: 'POST',
                url: './set.php?mod=announcement',
                data: { do: 'delete', id: id },
                dataType: 'json',
                success: function (data) {
                    if (data.code == 0) {
                        alert('删除成功');
                        location.reload();
                    } else {
                        alert(data.msg);
                    }
                }
            });
        }
    }
    function toggleAnnouncement(id, status) {
        const msg = status == 1 ? '启用' : '禁用';
        if (confirm('确定要' + msg + '这条公告吗？')) {
            $.ajax({
                type: 'POST',
                url: './set.php?mod=announcement',
                data: { do: 'toggle', id: id, status: status },
                dataType: 'json',
                success: function (data) {
                    if (data.code == 0) {
                        alert('操作成功');
                        location.reload();
                    } else {
                        alert(data.msg);
                    }
                }
            });
        }
    }
    window.deleteAnnouncement = deleteAnnouncement;
    window.toggleAnnouncement = toggleAnnouncement;
})(window, document, window.jQuery);
