(function (window, document, $) {
    'use strict';

    const KD = window.KD = window.KD || {};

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

    function getCsrfToken() {
        const input = document.querySelector('#addForm [name="csrf_token"]');
        return input ? input.value : '';
    }

    function batchAction(action) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            window.alert('请选择要操作的封禁记录');
            return;
        }
        if (!window.confirm('确定要删除选中的 ' + ids.length + ' 条封禁记录吗？')) {
            return;
        }
        $.post('./ipban.php', { ids: ids, do: action, csrf_token: getCsrfToken() }, function (data) {
            if (Number(data.code) === 0) {
                window.alert(data.msg);
                window.location.reload();
                return;
            }
            window.alert('操作失败');
        }, 'json');
    }

    function delIpban(id) {
        if (!window.confirm('确定要删除该封禁记录吗？')) {
            return;
        }
        $.post('./ipban.php', { action: 'delete', id: id, csrf_token: getCsrfToken() }, function (data) {
            if (Number(data.code) === 0) {
                window.alert(data.msg);
                window.location.reload();
                return;
            }
            window.alert('删除失败');
        }, 'json');
    }

    function showAddModal() {
        const modal = document.getElementById('addModal');
        if (modal) {
            modal.classList.add('show');
        }
    }

    function closeAddModal() {
        const modal = document.getElementById('addModal');
        if (modal) {
            modal.classList.remove('show');
        }
    }

    function addIpban() {
        const form = document.getElementById('addForm');
        if (!form) {
            return;
        }
        const formData = new FormData(form);
        const ip = String(formData.get('ip') || '').trim();
        if (!ip) {
            window.alert('请输入IP地址');
            return;
        }
        const ipPattern = /^(\d{1,3}\.){3}\d{1,3}$/;
        if (!ipPattern.test(ip)) {
            window.alert('请输入有效的IPv4地址');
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
            success: function (data) {
                if (Number(data.code) === 0) {
                    window.alert(data.msg);
                    closeAddModal();
                    window.location.reload();
                    return;
                }
                window.alert(data.msg || '添加失败');
            },
            error: function () {
                window.alert('网络错误，请重试');
            }
        });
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
        const modal = document.getElementById('addModal');
        if (modal) {
            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    closeAddModal();
                }
            });
        }
        document.addEventListener('click', function (event) {
            const target = event.target instanceof Element ? event.target : null;
            if (!target) {
                return;
            }
            const openBtn = target.closest('[data-ipban-open-add]');
            if (openBtn) {
                showAddModal();
                return;
            }
            const closeBtn = target.closest('[data-ipban-close-add]');
            if (closeBtn) {
                closeAddModal();
                return;
            }
            const addBtn = target.closest('[data-ipban-add]');
            if (addBtn) {
                addIpban();
                return;
            }
            const batchBtn = target.closest('[data-ipban-batch]');
            if (batchBtn) {
                batchAction(batchBtn.getAttribute('data-ipban-batch') || '');
                return;
            }
            const deleteBtn = target.closest('[data-ipban-delete]');
            if (deleteBtn) {
                delIpban(Number(deleteBtn.getAttribute('data-ipban-delete')) || 0);
            }
        });
    }

    bindEvents();

    KD.admin = KD.admin || {};
    KD.admin.ipban = {
        updateSelectedCount: updateSelectedCount,
        getSelectedIds: getSelectedIds,
        batchAction: batchAction,
        delIpban: delIpban,
        showAddModal: showAddModal,
        closeAddModal: closeAddModal,
        addIpban: addIpban
    };
})(window, document, window.jQuery);
