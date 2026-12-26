(function (window, document, $) {
    'use strict';

    const KD = window.KD || {};
    const disk = KD.disk;
    const state = disk.state;

    function toggleHide(id) {
        const token = disk.getCsrfToken();
        KD.postJson('../ajax.php?act=toggle_hide', {
            id: id,
            csrf_token: token
        }).done(function (res) {
            if (Number(res.code) === 0) {
                const toastText = Number(res.hide) === 1 ? '文件已隐藏' : '文件已显示';
                KD.notifySuccess(toastText, { time: 1400 }, function () {
                    if (disk.closeManageDialog) {
                        disk.closeManageDialog();
                    }
                    loadFolder(state.currentFolderId);
                });
            } else {
                KD.notifyError(res.msg);
            }
        });
    }

    function openSearchModal() {
        layer.prompt({ title: '搜索文件', formType: 0 }, function (value, index) {
            layer.close(index);
            doSearch(value);
        });
    }

    function doSearch(keyword) {
        if (!keyword) {
            loadFolder(state.currentFolderId);
            return;
        }
        const loadIndex = layer.load(1);
        KD.getJson('../ajax.php', {
            act: 'list',
            kw: keyword,
            t: Date.now()
        }).done(function (res) {
            layer.close(loadIndex);
            if (Number(res.code) === 0) {
                renderList(res, { sortable: false });
                $('#breadcrumb').html(
                    '<a href="#" data-breadcrumb-folder="0"><i class="fa fa-home"></i> 根目录</a>' +
                    '<span class="separator"><i class="fa fa-angle-right"></i></span>' +
                    '<span class="current">搜索结果: "' + disk.escapeHtml(keyword) + '"</span>'
                );
            } else {
                KD.notifyError(res.msg);
            }
        }).fail(function () {
            layer.close(loadIndex);
            KD.notifyError('搜索失败');
        });
    }

    function loadFolder(folderId, callback) {
        disk.setCurrentFolderId(folderId);
        const loadIndex = layer.load(1);
        KD.getJson('../ajax.php', {
            act: 'list',
            parent_id: folderId,
            t: Date.now()
        }).done(function (res) {
            layer.close(loadIndex);
            if (Number(res.code) === 0) {
                renderList(res);
                if (typeof callback === 'function') {
                    callback();
                }
            } else {
                KD.notifyError(res.msg);
            }
        }).fail(function () {
            layer.close(loadIndex);
            KD.notifyError('加载失败');
        });
    }

    function renderSelectCell(type, id, hash) {
        const idAttr = disk.escapeAttr(id);
        const hashAttr = hash === undefined ? '' : ' data-hash="' + disk.escapeAttr(hash) + '"';
        return '<td class="drive-select-cell"><div class="drive-select-inner">' +
            '<button type="button" class="drive-drag-handle" data-drag-handle aria-label="长按拖动排序" title="长按拖动排序" draggable="false">' +
            '<span class="drive-drag-dots" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>' +
            '</button>' +
            '<input type="checkbox" class="item-checkbox" data-type="' + type + '" data-id="' + idAttr + '"' + hashAttr + '>' +
            '</div></td>';
    }

    function renderFolderRow(folder) {
        const folderId = disk.escapeAttr(folder.folder_id);
        const safeName = disk.escapeHtml(folder.name);
        const attrName = disk.escapeAttr(folder.name);
        const updatedAt = disk.escapeHtml(folder.updated_at);

        return '<tr data-item-type="folder" data-item-id="' + folderId + '" ' +
            'data-item-name="' + attrName + '">' +
            renderSelectCell('folder', folder.folder_id) +
            '<td data-open-folder="' + folderId + '">' +
            '<div class="file-name">' +
            '<div class="folder-icon"><i class="fa fa-folder"></i></div>' +
            '<span class="name-text">' + safeName + '</span>' +
            '</div>' +
            '</td>' +
            '<td class="file-size">-</td>' +
            '<td class="file-time">' + updatedAt + '</td>' +
            '<td>' +
            '<button type="button" class="btn-manage-modern" data-manage-item="1">' +
            '<i class="fa fa-cog"></i> 管理' +
            '</button>' +
            '</td>' +
            '</tr>';
    }

    function renderFileRow(file) {
        const fileId = disk.escapeAttr(file.id);
        const safeName = disk.escapeHtml(file.name);
        const attrName = disk.escapeAttr(file.name);
        const attrHash = disk.escapeAttr(file.hash || '');
        const isHidden = Number(file.hide) === 1 || Number(file.pay_enabled) === 1 ? 1 : 0;
        const isPaid = Number(file.pay_enabled) === 1 ? 1 : 0;
        const hiddenBadge = isHidden
            ? '<span class="drive-hidden-badge"><i class="fa fa-eye-slash"></i>已隐藏</span>'
            : '';
        const viewUrl = disk.escapeAttr('../file.php?hash=' + encodeURIComponent(file.hash || '') + '&from=disk');

        return '<tr data-item-type="file" data-item-id="' + fileId + '" ' +
            'data-item-name="' + attrName + '" data-item-hash="' + attrHash + '" ' +
            'data-item-hide="' + isHidden + '" data-item-paid="' + isPaid + '">' +
            renderSelectCell('file', file.id, file.hash || '') +
            '<td>' +
            '<a href="' + viewUrl + '" target="_blank">' +
            '<div class="file-name">' +
            disk.driveFileVisual(file) +
            '<span class="name-text">' + safeName + '</span>' +
            hiddenBadge +
            '</div>' +
            '</a>' +
            '</td>' +
            '<td class="file-size">' + disk.formatSize(Number(file.size) || 0) + '</td>' +
            '<td class="file-time">' + disk.escapeHtml(file.addtime) + '</td>' +
            '<td>' +
            '<button type="button" class="btn-manage-modern" data-manage-item="1">' +
            '<i class="fa fa-cog"></i> 管理' +
            '</button>' +
            '</td>' +
            '</tr>';
    }

    function renderBreadcrumb(path) {
        let html = '<a href="#" data-breadcrumb-folder="0"><i class="fa fa-home"></i> 根目录</a>';
        if (Array.isArray(path)) {
            path.forEach(function (part) {
                const partId = disk.escapeAttr(part.folder_id);
                html += '<span class="separator"><i class="fa fa-angle-right"></i></span>';
                html += '<a href="#" data-breadcrumb-folder="' + partId + '">' +
                    disk.escapeHtml(part.name) + '</a>';
            });
        }
        $('#breadcrumb').html(html);
    }

    function renderList(data, options) {
        const sortable = !options || options.sortable !== false;
        $('#file-list-body').attr('data-sortable', sortable ? '1' : '0');
        if (data.quota && Number(data.quota.code) !== 0) {
            $('#quota-msg').text(data.quota.msg);
            $('#quota-alert').css('display', 'flex');
        } else {
            $('#quota-alert').hide();
        }

        renderBreadcrumb(data.path);

        let html = '';
        if (Array.isArray(data.folders)) {
            data.folders.forEach(function (folder) {
                html += renderFolderRow(folder);
            });
        }
        if (Array.isArray(data.files)) {
            data.files.forEach(function (file) {
                html += renderFileRow(file);
            });
        }
        if (html === '') {
            html = '<tr class="empty-row"><td colspan="5">' +
                '<div class="empty-state is-empty">' +
                '<i class="fa fa-folder-open-o"></i>' +
                '<p>空文件夹</p>' +
                '<span>当前目录还没有文件，点击「添加」上传文件</span>' +
                '</div>' +
                '</td></tr>';
        }

        $('#file-list-body').html(html);
        $('#check-all').prop('checked', false);

        let totalItems = 0;
        if (Array.isArray(data.folders)) {
            totalItems += data.folders.length;
        }
        if (Array.isArray(data.files)) {
            totalItems += data.files.length;
        }
        $('#drive-total').text(totalItems);

        if (disk.updateBatchActions) {
            disk.updateBatchActions();
        }
    }

    function createFolder() {
        layer.prompt({ title: '请输入文件夹名称', offset: 'auto' }, function (value, index) {
            KD.postJson('../ajax.php?act=create', {
                name: value,
                parent_id: state.currentFolderId
            }).done(function (res) {
                if (Number(res.code) === 0) {
                    KD.notifySuccess('创建成功', { time: 1400 }, function () {
                        loadFolder(state.currentFolderId, function () {
                            window.setTimeout(function () {
                                const $row = $('#file-list-body tr').filter(function () {
                                    return $(this).find('td:nth-child(2)').text().trim() === value;
                                });
                                if ($row.length > 0) {
                                    $row.addClass('new-item-highlight');
                                    $('html, body').animate({ scrollTop: $row.offset().top - 100 }, 500);
                                }
                            }, 200);
                        });
                    });
                } else {
                    KD.notifyError(res.msg);
                }
                layer.close(index);
            });
        });
    }

    function deleteItem(type, id, hash) {
        const message = type === 'folder' ? '确定要删除该文件夹及其内容吗？' : '确定要删除该文件吗？';
        layer.confirm(message, { icon: 3 }, function (index) {
            const url = type === 'folder' ? '../ajax.php?act=delete' : '../ajax.php?act=delete_file';
            const payload = type === 'folder'
                ? { folder_id: id }
                : { hash: hash, csrf_token: $('#csrf_token').val() };
            KD.postJson(url, payload).done(function (res) {
                if (Number(res.code) === 0) {
                    KD.notifySuccess('删除成功', { time: 1400 }, function () {
                        loadFolder(state.currentFolderId);
                        $('#context-menu').hide();
                        if (disk.closeManageDialog) {
                            disk.closeManageDialog();
                        }
                    });
                } else {
                    KD.notifyError(res.msg);
                }
                layer.close(index);
            });
        });
    }

    function bindListEvents() {
        $('#breadcrumb').on('click', '[data-breadcrumb-folder]', function (event) {
            event.preventDefault();
            const folderId = Number($(this).attr('data-breadcrumb-folder')) || 0;
            loadFolder(folderId);
        });

        const $listBody = $('#file-list-body');

        $listBody.on('contextmenu', 'tr[data-item-type]', function (event) {
            const $row = $(this);
            const type = $row.attr('data-item-type') || '';
            const id = Number($row.attr('data-item-id')) || 0;
            const name = $row.attr('data-item-name') || '';
            const hash = $row.attr('data-item-hash') || '';
            if (typeof disk.showContextMenu === 'function') {
                disk.showContextMenu(event, type, id, name, hash);
            }
        });

        $listBody.on('click', '[data-open-folder]', function () {
            const folderId = Number($(this).attr('data-open-folder')) || 0;
            loadFolder(folderId);
        });

        $listBody.on('click', '[data-manage-item]', function (event) {
            event.stopPropagation();
            const $row = $(this).closest('tr[data-item-type]');
            const type = $row.attr('data-item-type') || '';
            const id = Number($row.attr('data-item-id')) || 0;
            const name = $row.attr('data-item-name') || '';
            if (type === 'folder') {
                if (typeof disk.manageItem === 'function') {
                    disk.manageItem('folder', id, name);
                }
                return;
            }
            const hash = $row.attr('data-item-hash') || '';
            const hide = Number($row.attr('data-item-hide')) || 0;
            const paid = Number($row.attr('data-item-paid')) || 0;
            if (typeof disk.manageItem === 'function') {
                disk.manageItem('file', id, name, hash, hide, paid);
            }
        });
    }

    $(document).ready(bindListEvents);

    disk.toggleHide = toggleHide;
    disk.openSearchModal = openSearchModal;
    disk.doSearch = doSearch;
    disk.loadFolder = loadFolder;
    disk.renderList = renderList;
    disk.createFolder = createFolder;
    disk.deleteItem = deleteItem;
})(window, document, window.jQuery);
