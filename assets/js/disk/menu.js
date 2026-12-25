(function (window, $) {
    'use strict';

    const disk = window.KD.disk;
    const state = disk.state;

    function showContextMenu(e, type, id, name, hash) {
        e.preventDefault();
        state.currentRightClickItem = { type: type, id: id, name: name, hash: hash };
        $('#context-menu').css({ top: e.pageY + 'px', left: e.pageX + 'px' }).show();
        if (type == 'file') {
            $('#menu-pwd').show();
            $('#menu-copy').show();
        } else {
            $('#menu-pwd').hide();
            $('#menu-copy').hide();
        }
    }

    function quickAction(action, type, id, name) {
        state.currentRightClickItem = { type: type, id: id, name: name };
        menuAction(action);
    }

    function openPasswordDialog(fileId) {
        $.post('../ajax.php?act=get_password', { file_id: fileId }, function (res) {
            const oldPwdVal = res.code == 0 && res.password ? disk.escapeHtml(res.password) : '';
            layer.open({
                type: 1,
                title: '设置/修改密码',
                content: '<div style="padding:20px"><input type="text" id="old_pwd" class="form-control" placeholder="原密码(若无留空)" value="' + oldPwdVal + '"><br><input type="password" id="new_pwd" class="form-control" placeholder="新密码(留空则清除)"></div>',
                btn: ['确定', '取消'],
                yes: function (index) {
                    const oldPwd = $('#old_pwd').val();
                    const newPwd = $('#new_pwd').val();
                    $.post('../ajax.php?act=set_password', { file_id: fileId, password: newPwd, old_password: oldPwd }, function (saveRes) {
                        if (saveRes.code == 0) {
                            layer.msg('设置成功', { icon: 1, time: 1200 }, function () {
                                layer.close(index);
                            });
                        } else {
                            layer.msg(saveRes.msg, { icon: 2 });
                        }
                    }, 'json');
                }
            });
        }, 'json');
    }

    function moveOrCopyItem(action, item) {
        openFolderSelector(function (targetId) {
            if (action == 'move') {
                const data = { target_id: targetId };
                if (item.type == 'folder') data.folder_ids = [item.id];
                else data.file_ids = [item.id];
                $.post('../ajax.php?act=move', data, function (res) {
                    if (res.code == 0) {
                        layer.msg('移动成功', { icon: 1, time: 1200 }, function () {
                            disk.loadFolder(state.currentFolderId);
                        });
                    } else {
                        layer.msg(res.msg, { icon: 2 });
                    }
                }, 'json');
                return;
            }
            if (item.type == 'file') {
                $.post('../ajax.php?act=batch_copy', { file_ids: [item.id], target_id: targetId }, function (res) {
                    if (res.code == 0) {
                        layer.msg('复制成功', { icon: 1, time: 1200 });
                        disk.loadFolder(state.currentFolderId);
                    } else {
                        layer.msg(res.msg, { icon: 2 });
                    }
                }, 'json');
            } else {
                layer.msg('暂不支持文件夹复制', { icon: 2 });
            }
        });
    }

    function menuAction(action) {
        const item = state.currentRightClickItem;
        if (!item) return;

        if (action == 'share') {
            if (item.type == 'folder') {
                disk.openShareSettings(item.id);
            } else {
                layer.msg('只有文件夹可以设置分享', { icon: 2 });
            }
        } else if (action == 'rename') {
            const title = item.type == 'folder' ? '重命名' : '重命名文件';
            const act = item.type == 'folder' ? 'rename' : 'rename_file';
            layer.prompt({ title: title, value: item.name }, function (value, index) {
                const payload = item.type == 'folder' ? { folder_id: item.id, new_name: value } : { file_id: item.id, new_name: value };
                $.post('../ajax.php?act=' + act, payload, function (res) {
                    if (res.code == 0) {
                        layer.msg('重命名成功', { icon: 1, time: 1200 }, function () {
                            disk.loadFolder(state.currentFolderId);
                        });
                    } else {
                        layer.msg(res.msg, { icon: 2 });
                    }
                    layer.close(index);
                }, 'json');
            });
        } else if (action == 'password') {
            if (item.type == 'file') {
                openPasswordDialog(item.id);
            }
        } else if (action == 'delete') {
            if (item.type == 'folder') disk.deleteItem('folder', item.id);
            else disk.deleteItem('file', item.id, item.hash);
        } else if (action == 'toggle_hide') {
            disk.toggleHide(item.id, null, true);
        } else if (action == 'move' || action == 'copy') {
            moveOrCopyItem(action, item);
        }
    }

    function openFolderSelector(callback) {
        state.fsSelectedFolderId = null;
        state.fsCurrentFolderId = 0;

        layer.open({
            type: 1,
            skin: 'layer-no-padding',
            title: '选择目标文件夹',
            area: ['300px', '400px'],
            content: $('#folder-selector-tpl').html(),
            btn: ['确定', '取消'],
            success: function () {
                loadSelectorFolder(0);
            },
            yes: function (index) {
                if (state.fsSelectedFolderId === null) {
                    layer.msg('请选择一个文件夹', { icon: 2 });
                    return;
                }
                callback(state.fsSelectedFolderId);
                layer.close(index);
            }
        });
    }

    function loadSelectorFolder(folderId) {
        state.fsCurrentFolderId = folderId;
        $('#fs-tree').html('<div style="text-align:center;padding:10px;"><i class="fa fa-spinner fa-spin"></i> 加载中...</div>');

        $.get('../ajax.php', { act: 'list', parent_id: folderId }, function (res) {
            const $container = $('.layui-layer-content');
            if (res.code != 0) {
                $container.find('#fs-tree').html('<div class="text-danger">加载失败</div>');
                return;
            }
            let pathStr = '/';
            let parentId = 0;
            if (res.path && res.path.length > 0) {
                pathStr = '';
                res.path.forEach(function (part) {
                    pathStr += '/' + part.name;
                });
                parentId = res.path[res.path.length - 1].parent_id;
            }
            disk.setSelectorParentId(parentId);
            $container.find('#fs-current-path').text(pathStr);
            $container.find('button[onclick*="loadSelectorFolder(fsCurrentParentId)"]').attr('onclick', 'loadSelectorFolder(' + parentId + ')');

            let html = '<div class="folder-tree-item" onclick="selectFsItem(' + folderId + ', this)"><i class="fa fa-folder-open"></i> . (当前文件夹)</div>';
            if (res.folders) {
                res.folders.forEach(function (folder) {
                    html += '<div class="folder-tree-item" onclick="selectFsItem(' + folder.folder_id + ', this)" ondblclick="loadSelectorFolder(' + folder.folder_id + ')">' +
                        '<i class="fa fa-folder"></i> ' + disk.escapeHtml(folder.name) +
                        '<button class="btn btn-xs btn-default pull-right" onclick="event.stopPropagation();loadSelectorFolder(' + folder.folder_id + ')">进入</button>' +
                        '</div>';
                });
            }
            $container.find('#fs-tree').html(html);
        }, 'json');
    }

    function selectFsItem(folderId, elem) {
        $('.folder-tree-item').removeClass('selected');
        $(elem).addClass('selected');
        state.fsSelectedFolderId = folderId;
    }

    disk.openFolderSelector = openFolderSelector;
    disk.loadSelectorFolder = loadSelectorFolder;
    disk.selectFsItem = selectFsItem;

    window.showContextMenu = showContextMenu;
    window.quickAction = quickAction;
    window.menuAction = menuAction;
    window.openFolderSelector = openFolderSelector;
    window.loadSelectorFolder = loadSelectorFolder;
    window.selectFsItem = selectFsItem;
})(window, window.jQuery);
