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
        const input = document.querySelector('#generateForm [name="csrf_token"]');
        return input ? input.value : '';
    }

    function handleActionResponse(data, fallbackMessage) {
        if (Number(data.code) === 0) {
            window.alert(data.msg);
            window.location.reload();
            return;
        }
        window.alert(data.msg || fallbackMessage);
    }

    function reportRequestError(xhr, status, error) {
        window.alert('请求失败: ' + status + ' - ' + error);
    }

    function batchAction(action) {
        const ids = getSelectedIds();
        if (ids.length === 0) {
            window.alert('请选择要操作的卡密');
            return;
        }
        if (!window.confirm('确定要删除选中的 ' + ids.length + ' 张卡密吗？')) {
            return;
        }
        $.post('./card.php', { ids: ids, do: action, csrf_token: getCsrfToken() }, function (data) {
            handleActionResponse(data, '操作失败');
        }, 'json').fail(reportRequestError);
    }

    function delCard(id) {
        if (!window.confirm('确定要删除该卡密吗？')) {
            return;
        }
        $.post('./card.php', { action: 'delete', id: id, csrf_token: getCsrfToken() }, function (data) {
            handleActionResponse(data, '删除失败');
        }, 'json').fail(reportRequestError);
    }

    function showGenerateModal() {
        const modal = document.getElementById('generateModal');
        if (modal) {
            modal.classList.add('show');
        }
    }

    function closeGenerateModal() {
        const modal = document.getElementById('generateModal');
        if (modal) {
            modal.classList.remove('show');
        }
    }

    function updateValueLabel() {
        const typeSelect = document.getElementById('cardType');
        const label = document.getElementById('valueLabel');
        const unit = document.getElementById('valueUnit');
        if (!typeSelect || !label || !unit) {
            return;
        }
        const type = typeSelect.value;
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
        if (!form) {
            return;
        }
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
                if (Number(data.code) === 0) {
                    window.alert(data.msg);
                    closeGenerateModal();
                    window.location.reload();
                    return;
                }
                window.alert(data.msg || '生成失败');
            },
            error: function (xhr, status, error) {
                window.alert('请求失败: ' + status + ' - ' + error);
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
        const modal = document.getElementById('generateModal');
        if (modal) {
            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    closeGenerateModal();
                }
            });
        }
        const typeSelect = document.getElementById('cardType');
        if (typeSelect) {
            typeSelect.addEventListener('change', updateValueLabel);
        }
        document.addEventListener('click', function (event) {
            const target = event.target instanceof Element ? event.target : null;
            if (!target) {
                return;
            }
            const openBtn = target.closest('[data-card-open-generate]');
            if (openBtn) {
                showGenerateModal();
                return;
            }
            const closeBtn = target.closest('[data-card-close-generate]');
            if (closeBtn) {
                closeGenerateModal();
                return;
            }
            const generateBtn = target.closest('[data-card-generate]');
            if (generateBtn) {
                generateCards();
                return;
            }
            const batchBtn = target.closest('[data-card-batch]');
            if (batchBtn) {
                batchAction(batchBtn.getAttribute('data-card-batch') || '');
                return;
            }
            const deleteBtn = target.closest('[data-card-delete]');
            if (deleteBtn) {
                delCard(Number(deleteBtn.getAttribute('data-card-delete')) || 0);
            }
        });
    }

    bindEvents();

    KD.admin = KD.admin || {};
    KD.admin.card = {
        updateSelectedCount: updateSelectedCount,
        getSelectedIds: getSelectedIds,
        batchAction: batchAction,
        delCard: delCard,
        showGenerateModal: showGenerateModal,
        closeGenerateModal: closeGenerateModal,
        updateValueLabel: updateValueLabel,
        generateCards: generateCards
    };
})(window, document, window.jQuery);
