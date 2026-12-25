(function (window, document, $) {
    'use strict';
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
    function getCsrfToken() {
        return document.querySelector('#generateForm [name="csrf_token"]').value;
    }
    function handleActionResponse(data, fallbackMessage) {
        if (data.code === 0) {
            alert(data.msg);
            location.reload();
        } else {
            alert(data.msg || fallbackMessage);
        }
    }
    function reportRequestError(xhr, status, error) {
        alert('请求失败: ' + status + ' - ' + error);
    }
    function batchAction(action) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            alert('请选择要操作的卡密');
            return;
        }
        if (!confirm('确定要删除选中的 ' + ids.length + ' 张卡密吗？')) return;
        $.post('./card.php', { ids: ids, do: action, csrf_token: getCsrfToken() }, function (data) {
            handleActionResponse(data, '操作失败');
        }, 'json').fail(reportRequestError);
    }
    function delCard(id) {
        if (!confirm('确定要删除该卡密吗？')) return;
        $.post('./card.php', { action: 'delete', id: id, csrf_token: getCsrfToken() }, function (data) {
            handleActionResponse(data, '删除失败');
        }, 'json').fail(reportRequestError);
    }
    function showGenerateModal() {
        document.getElementById('generateModal').classList.add('show');
    }
    function closeGenerateModal() {
        document.getElementById('generateModal').classList.remove('show');
    }
    function updateValueLabel() {
        const type = document.getElementById('cardType').value;
        const label = document.getElementById('valueLabel');
        const unit = document.getElementById('valueUnit');
        if (type === 'storage' || type === 'both') {
            label.textContent = '存储空间 (MB)';
            unit.textContent = 'MB';
        } else if (type === 'traffic') {
            label.textContent = '流量 (MB)';
            unit.textContent = 'MB';
        } else if (type === 'vip') {
            label.textContent = 'VIP天数';
            unit.textContent = '天';
        }
    }
    function generateCards() {
        const form = document.getElementById('generateForm');
        const formData = new FormData(form);
        $.ajax({
            url: './card.php',
            type: 'POST',
            data: {
                action: 'generate',
                csrf_token: formData.get('csrf_token'),
                count: formData.get('count'),
                type: formData.get('type'),
                value: formData.get('value'),
                days: formData.get('days')
            },
            dataType: 'json',
            success: function (data) {
                if (data.code === 0) {
                    alert(data.msg);
                    closeGenerateModal();
                    location.reload();
                } else {
                    alert(data.msg || '生成失败');
                }
            },
            error: function (xhr, status, error) {
                alert('请求失败: ' + status + ' - ' + error);
            }
        });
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
    document.getElementById('generateModal').addEventListener('click', function (e) {
        if (e.target === this) {
            closeGenerateModal();
        }
    });
    window.updateSelectedCount = updateSelectedCount;
    window.getSelectedIds = getSelectedIds;
    window.batchAction = batchAction;
    window.delCard = delCard;
    window.showGenerateModal = showGenerateModal;
    window.closeGenerateModal = closeGenerateModal;
    window.updateValueLabel = updateValueLabel;
    window.generateCards = generateCards;
})(window, document, window.jQuery);
