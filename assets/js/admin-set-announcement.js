(function (window, document, $) {
    'use strict';

    function deleteAnnouncement(id) {
        if (!window.confirm('确定要删除这条公告吗？')) {
            return;
        }
        $.ajax({
            type: 'POST',
            url: './set.php?mode=announcement',
            data: { do: 'delete', id: id },
            dataType: 'json',
            success: function (data) {
                if (Number(data.code) === 0) {
                    window.alert('删除成功');
                    window.location.reload();
                    return;
                }
                window.alert(data.msg);
            }
        });
    }

    function toggleAnnouncement(id, status) {
        const message = Number(status) === 1 ? '启用' : '禁用';
        if (!window.confirm('确定要' + message + '这条公告吗？')) {
            return;
        }
        $.ajax({
            type: 'POST',
            url: './set.php?mode=announcement',
            data: { do: 'toggle', id: id, status: status },
            dataType: 'json',
            success: function (data) {
                if (Number(data.code) === 0) {
                    window.alert('操作成功');
                    window.location.reload();
                    return;
                }
                window.alert(data.msg);
            }
        });
    }

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        const toggleBtn = target.closest('[data-announcement-toggle]');
        if (toggleBtn) {
            toggleAnnouncement(
                Number(toggleBtn.getAttribute('data-announcement-toggle')) || 0,
                Number(toggleBtn.getAttribute('data-announcement-status')) || 0
            );
            return;
        }
        const deleteBtn = target.closest('[data-announcement-delete]');
        if (deleteBtn) {
            deleteAnnouncement(Number(deleteBtn.getAttribute('data-announcement-delete')) || 0);
        }
    });
})(window, document, window.jQuery);
