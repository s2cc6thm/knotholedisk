(function (window, $) {
    'use strict';

    const disk = window.KD.disk;
    const state = disk.state;

    function toggleHide(id) {
        const token = disk.getCsrfToken();
        $.post('../ajax.php?act=toggle_hide', { id: id, csrf_token: token }, function (res) {
            if (res.code == 0) {
                const toastText = res.hide == 1 ? '文件已隐藏' : '文件已显示';
                layer.msg(toastText, { icon: 1, time: 1400 }, function () {
                    if (disk.closeManageDialog) {
                        disk.closeManageDialog();
                    }
                    loadFolder(state.currentFolderId);
                });
            } else {
                layer.msg(res.msg, { icon: 2 });
            }
        }, 'json');
    }

    function openSearchModal() {
        layer.prompt({ title: '搜索文件', formType: 0 }, function (value, index) {
            layer.close(index);
            doSearch(value);
        });
    }

    function doSearch(kw) {
        if (!kw) {
            loadFolder(state.currentFolderId);
            return;
        }
        const loadIndex = layer.load(1);
        $.get('../ajax.php', { act: 'list', kw: kw, t: Date.now() }, function (res) {
            layer.close(loadIndex);
            if (res.code == 0) {
                renderList(res);
                $('#breadcrumb').html(
                    '<a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a>' +
                    '<span class="separator"><i class="fa fa-angle-right"></i></span>' +
                    '<span class="current">搜索结果: "' + disk.escapeHtml(kw) + '"</span>'
                );
            } else {
                layer.msg(res.msg, { icon: 2 });
            }
        }, 'json').fail(function () {
            layer.close(loadIndex);
            layer.msg('搜索失败', { icon: 2 });
        });
    }

    function loadFolder(folderId, callback) {
        disk.setCurrentFolderId(folderId);
        const loadIndex = layer.load(1);
        $.get('../ajax.php', { act: 'list', parent_id: folderId, t: Date.now() }, function (res) {
            layer.close(loadIndex);
            if (res.code == 0) {
                renderList(res);
                if (typeof callback === 'function') {
                    callback();
                }
            } else {
                layer.msg(res.msg, { icon: 2 });
            }
        }, 'json').fail(function () {
            layer.close(loadIndex);
            layer.msg('加载失败', { icon: 2 });
        });
    }

    function renderFolderRow(folder) {
        const safeName = disk.escapeHtml(folder.name);
        const jsName = disk.escapeHtml(disk.escapeJsStr(folder.name));
        return '<tr oncontextmenu="showContextMenu(event, \'folder\', ' + folder.folder_id + ', \'' + jsName + '\')">' +
            '<td><input type="checkbox" class="item-checkbox" data-type="folder" data-id="' + folder.folder_id + '"></td>' +
            '<td onclick="loadFolder(' + folder.folder_id + ')"><div class="file-name"><div class="folder-icon"><i class="fa fa-folder"></i></div><span class="name-text">' + safeName + '</span></div></td>' +
            '<td class="file-size">-</td>' +
            '<td class="file-time">' + disk.escapeHtml(folder.updated_at) + '</td>' +
            '<td><button class="btn-manage-modern" onclick="event.stopPropagation(); manageItem(\'folder\', ' + folder.folder_id + ', \'' + jsName + '\', ' + (folder.sort || 0) + ')"><i class="fa fa-cog"></i> 管理</button></td>' +
            '</tr>';
    }

    function renderFileRow(file) {
        const safeName = disk.escapeHtml(file.name);
        const jsName = disk.escapeHtml(disk.escapeJsStr(file.name));
        const jsHash = disk.escapeHtml(disk.escapeJsStr(file.hash));
        const isHidden = file.hide == 1 || file.pay_enabled == 1;
        const isPaid = file.pay_enabled == 1 ? 1 : 0;
        const hiddenBadge = isHidden ? '<span class="drive-hidden-badge"><i class="fa fa-eye-slash"></i>已隐藏</span>' : '';
        return '<tr oncontextmenu="showContextMenu(event, \'file\', ' + file.id + ', \'' + jsName + '\', \'' + jsHash + '\')">' +
            '<td><input type="checkbox" class="item-checkbox" data-type="file" data-id="' + file.id + '" data-hash="' + disk.escapeHtml(file.hash) + '"></td>' +
            '<td><a href="../file.php?hash=' + encodeURIComponent(file.hash || '') + '&from=disk" target="_blank"><div class="file-name">' + disk.driveFileVisual(file) + '<span class="name-text">' + safeName + '</span>' + hiddenBadge + '</div></a></td>' +
            '<td class="file-size">' + disk.formatSize(file.size) + '</td>' +
            '<td class="file-time">' + disk.escapeHtml(file.addtime) + '</td>' +
            '<td><button class="btn-manage-modern" onclick="event.stopPropagation(); manageItem(\'file\', ' + file.id + ', \'' + jsName + '\', 0, \'' + jsHash + '\', ' + (isHidden ? 1 : 0) + ', ' + isPaid + ')"><i class="fa fa-cog"></i> 管理</button></td>' +
            '</tr>';
    }

    function renderList(data) {
        if (data.quota && data.quota.code !== 0) {
            $('#quota-msg').text(data.quota.msg);
            $('#quota-alert').css('display', 'flex');
        } else {
            $('#quota-alert').hide();
        }

        let bcHtml = '<a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a>';
        if (data.path) {
            data.path.forEach(function (part) {
                bcHtml += '<span class="separator"><i class="fa fa-angle-right"></i></span>';
                bcHtml += '<a href="javascript:loadFolder(' + part.folder_id + ')">' + disk.escapeHtml(part.name) + '</a>';
            });
        }
        $('#breadcrumb').html(bcHtml);

        let html = '';
        if (data.folders && Array.isArray(data.folders)) {
            data.folders.forEach(function (folder) {
                html += renderFolderRow(folder);
            });
        }
        if (data.files) {
            data.files.forEach(function (file) {
                html += renderFileRow(file);
            });
        }
        if (html === '') {
            html = '<tr class="empty-row"><td colspan="5"><div class="empty-state"><i class="fa fa-folder-open-o"></i><p>空文件夹</p><span>当前目录还没有文件，点击「添加」上传文件</span></div></td></tr>';
        }

        $('#file-list-body').html(html);
        $('#check-all').prop('checked', false);
        let totalItems = 0;
        if (data.folders && Array.isArray(data.folders)) totalItems += data.folders.length;
        if (data.files && Array.isArray(data.files)) totalItems += data.files.length;
        $('#drive-total').text(totalItems);
        if (disk.updateBatchActions) {
            disk.updateBatchActions();
        }
    }

    function createFolder() {
        layer.prompt({ title: '请输入文件夹名称', offset: 'auto' }, function (value, index) {
            $.post('../ajax.php?act=create', { name: value, parent_id: state.currentFolderId }, function (res) {
                if (res.code == 0) {
                    layer.msg('创建成功', { icon: 1, time: 1400 }, function () {
                        loadFolder(state.currentFolderId, function () {
                            setTimeout(function () {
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
                    layer.msg(res.msg, { icon: 2 });
                }
                layer.close(index);
            }, 'json');
        });
    }

    function deleteItem(type, id, hash) {
        const msg = type == 'folder' ? '确定要删除该文件夹及其内容吗？' : '确定要删除该文件吗？';
        layer.confirm(msg, { icon: 3 }, function (index) {
            const url = type == 'folder' ? '../ajax.php?act=delete' : '../ajax.php?act=deleteFile';
            const payload = type == 'folder' ? { folder_id: id } : { hash: hash, csrf_token: $('#csrf_token').val() };
            $.post(url, payload, function (res) {
                if (res.code == 0) {
                    layer.msg('删除成功', { icon: 1, time: 1400 }, function () {
                        loadFolder(state.currentFolderId);
                        $('#context-menu').hide();
                        if (disk.closeManageDialog) {
                            disk.closeManageDialog();
                        }
                    });
                } else {
                    layer.msg(res.msg, { icon: 2 });
                }
                layer.close(index);
            }, 'json');
        });
    }

    disk.toggleHide = toggleHide;
    disk.openSearchModal = openSearchModal;
    disk.doSearch = doSearch;
    disk.loadFolder = loadFolder;
    disk.renderList = renderList;
    disk.createFolder = createFolder;
    disk.deleteItem = deleteItem;

    window.toggleHide = toggleHide;
    window.openSearchModal = openSearchModal;
    window.doSearch = doSearch;
    window.loadFolder = loadFolder;
    window.renderList = renderList;
    window.createFolder = createFolder;
    window.deleteItem = deleteItem;
})(window, window.jQuery);
