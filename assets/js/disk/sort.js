(function (window, document) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const LONG_PRESS_MS = 360;
    const CANCEL_DISTANCE = 18;
    let drag = null;
    let suppressClick = false;

    function listBody() {
        return document.getElementById('file-list-body');
    }

    function rowsOfType(type) {
        return Array.prototype.slice.call(
            document.querySelectorAll('#file-list-body tr[data-item-type="' + type + '"]')
        );
    }

    function rowIds(rows) {
        return rows.map(function (row) {
            return Number(row.getAttribute('data-item-id')) || 0;
        }).filter(function (id) {
            return id > 0;
        });
    }

    function clearTimer(state) {
        if (state.timer !== null) {
            window.clearTimeout(state.timer);
            state.timer = null;
        }
    }

    function activate(state) {
        if (drag !== state) {
            return;
        }
        state.active = true;
        state.row.classList.add('is-dragging');
        state.handle.classList.add('is-active');
        document.body.classList.add('drive-sorting');
    }

    function placeRow(state, clientY) {
        const tbody = listBody();
        if (!tbody) {
            return;
        }
        const candidates = rowsOfType(state.type).filter(function (row) {
            return row !== state.row;
        });
        const target = candidates.find(function (row) {
            const rect = row.getBoundingClientRect();
            return clientY < rect.top + rect.height / 2;
        });
        if (target) {
            if (state.row.nextElementSibling !== target) {
                tbody.insertBefore(state.row, target);
            }
            return;
        }
        const typedRows = rowsOfType(state.type);
        const lastRow = typedRows[typedRows.length - 1];
        if (lastRow && lastRow !== state.row) {
            tbody.insertBefore(state.row, lastRow.nextElementSibling);
        }
    }

    function restoreOrder(state) {
        const tbody = listBody();
        if (!tbody) {
            return;
        }
        const rowsById = {};
        rowsOfType(state.type).forEach(function (row) {
            rowsById[Number(row.getAttribute('data-item-id')) || 0] = row;
        });
        const anchor = state.type === 'folder' ? tbody.querySelector('tr[data-item-type="file"]') : null;
        state.originalIds.forEach(function (id) {
            const row = rowsById[id];
            if (row) {
                tbody.insertBefore(row, anchor);
            }
        });
    }

    function saveOrder(type, ids) {
        const folderId = Number(KD.disk.state.currentFolderId) || 0;
        KD.postJson('../ajax.php?act=sort_items', {
            type: type,
            folder_id: folderId,
            ids: ids,
            csrf_token: KD.disk.getCsrfToken()
        }).done(function (res) {
            if (Number(res.code) === 0) {
                KD.notifySuccess('排序已保存', { time: 1000 });
                return;
            }
            KD.notifyError(res.msg || '排序保存失败');
            KD.disk.loadFolder(folderId);
        }).fail(function () {
            KD.notifyError('排序保存失败，请检查网络后重试');
            KD.disk.loadFolder(folderId);
        });
    }

    function finish(state) {
        clearTimer(state);
        state.row.classList.remove('is-dragging');
        state.handle.classList.remove('is-active');
        document.body.classList.remove('drive-sorting');
        if (state.handle.hasPointerCapture && state.handle.hasPointerCapture(state.pointerId)) {
            try {
                state.handle.releasePointerCapture(state.pointerId);
            } catch (error) {
                state.pointerId = null;
            }
        }
    }

    function endDrag(event, cancelled) {
        if (!drag || (event && event.pointerId !== undefined && event.pointerId !== drag.pointerId)) {
            return;
        }
        const state = drag;
        drag = null;
        finish(state);
        if (!state.active) {
            return;
        }
        suppressClick = true;
        window.setTimeout(function () {
            suppressClick = false;
        }, 0);
        if (cancelled) {
            restoreOrder(state);
            return;
        }
        const ids = rowIds(rowsOfType(state.type));
        if (ids.join(',') !== state.originalIds.join(',')) {
            saveOrder(state.type, ids);
        }
    }

    document.addEventListener('pointerdown', function (event) {
        const tbody = listBody();
        if (!tbody || tbody.getAttribute('data-sortable') === '0') {
            return;
        }
        if (event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }
        const target = event.target;
        const handle = target && target.closest ? target.closest('#file-list-body [data-drag-handle]') : null;
        const row = handle && handle.closest('tr[data-item-type]');
        if (!row) {
            return;
        }
        if (drag) {
            endDrag(null, true);
        }
        event.preventDefault();
        const type = row.getAttribute('data-item-type') || '';
        const state = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            row: row,
            handle: handle,
            type: type,
            originalIds: rowIds(rowsOfType(type)),
            active: false,
            timer: null
        };
        drag = state;
        state.timer = window.setTimeout(function () {
            activate(state);
        }, LONG_PRESS_MS);
        if (handle.setPointerCapture) {
            try {
                handle.setPointerCapture(event.pointerId);
            } catch (error) {
                state.captureFailed = true;
            }
        }
    });

    document.addEventListener('pointermove', function (event) {
        if (!drag || event.pointerId !== drag.pointerId) {
            return;
        }
        if (!drag.active) {
            const dx = event.clientX - drag.startX;
            const dy = event.clientY - drag.startY;
            if (Math.hypot(dx, dy) > CANCEL_DISTANCE) {
                endDrag(event, true);
            }
            return;
        }
        event.preventDefault();
        placeRow(drag, event.clientY);
    }, { passive: false });

    document.addEventListener('pointerup', function (event) {
        endDrag(event, false);
    });

    document.addEventListener('pointercancel', function (event) {
        endDrag(event, true);
    });

    document.addEventListener('click', function (event) {
        if (suppressClick) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    document.addEventListener('contextmenu', function (event) {
        const target = event.target;
        if (target && target.closest && target.closest('#file-list-body [data-drag-handle]')) {
            event.preventDefault();
        }
    });
})(window, document);
