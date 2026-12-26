(function (window, $) {
    'use strict';

    const KD = window.KD || {};
    const disk = KD.disk;
    const state = disk.state;

    function showContextMenu(e, type, id, name, hash) {
        e.preventDefault();
        state.currentRightClickItem = { type: type, id: id, name: name, hash: hash };
        $('#context-menu').css({ top: e.pageY + 'px', left: e.pageX + 'px' }).show();
        if (type === 'file') {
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

    function buildPasswordModalHtml(hasPassword) {
        const oldField = hasPassword
            ? '<input type="password" id="old_pwd" class="form-control" placeholder="原密码（当前已设密，修改或清除请先输入原密码）">'
            : '<input type="password" id="old_pwd" class="form-control" placeholder="原密码（当前未设密，无需填写）" disabled>';
        return '<div class="disk-password-modal">' +
            oldField +
            '<br>' +
            '<input type="password" id="new_pwd" class="form-control" placeholder="新密码(留空则清除)">' +
            '</div>';
    }

    function openPasswordDialog(fileId) {
        KD.postJson('../ajax.php?act=get_password', { file_id: fileId }).done(function (res) {
            const hasPassword = Number(res.code) === 0 && res.has_password === true;
            layer.open({
                type: 1,
                title: '设置/修改密码',
                content: buildPasswordModalHtml(hasPassword),
                btn: ['确定', '取消'],
                yes: function (index) {
                    const oldPwd = hasPassword ? String($('#old_pwd').val() || '') : '';
                    const newPwd = String($('#new_pwd').val() || '');
                    KD.postJson('../ajax.php?act=set_password', {
                        file_id: fileId,
                        password: newPwd,
                        old_password: oldPwd
                    }).done(function (saveRes) {
                        if (saveRes.code === 0) {
                            KD.notifySuccess('设置成功', { time: 1200 }, function () {
                                layer.close(index);
                            });
                        } else {
                            KD.notifyError(saveRes.msg);
                        }
                    });
                }
            });
        });
    }

    function moveOrCopyItem(action, item) {
        openFolderSelector(function (targetId) {
            if (action === 'move') {
                const data = { target_folder_id: targetId };
                if (item.type === 'folder') data.folder_ids = [item.id];
                else data.file_ids = [item.id];
                KD.postJson('../ajax.php?act=move', data).done(function (res) {
                    if (res.code === 0) {
                        KD.notifySuccess('移动成功', { time: 1200 }, function () {
                            disk.loadFolder(state.currentFolderId);
                        });
                    } else {
                        KD.notifyError(res.msg);
                    }
                });
                return;
            }
            if (item.type === 'file') {
                KD.postJson('../ajax.php?act=batch_copy', {
                    file_ids: [item.id],
                    target_folder_id: targetId
                }).done(function (res) {
                    if (res.code === 0) {
                        KD.notifySuccess('复制成功', { time: 1200 });
                        disk.loadFolder(state.currentFolderId);
                    } else {
                        KD.notifyError(res.msg);
                    }
                });
            } else {
                KD.notifyError('暂不支持文件夹复制');
            }
        });
    }

    function menuAction(action) {
        const item = state.currentRightClickItem;
        if (!item) return;

        if (action === 'share') {
            if (item.type === 'folder') {
                disk.openShareSettings(item.id);
            } else {
                KD.notifyError('只有文件夹可以设置分享');
            }
        } else if (action === 'rename') {
            const title = item.type === 'folder' ? '重命名' : '重命名文件';
            const act = item.type === 'folder' ? 'rename' : 'rename_file';
            layer.prompt({ title: title, value: item.name }, function (value, index) {
                const payload = item.type === 'folder'
                    ? { folder_id: item.id, new_name: value }
                    : { file_id: item.id, new_name: value };
                KD.postJson('../ajax.php?act=' + act, payload).done(function (res) {
                    if (res.code === 0) {
                        KD.notifySuccess('重命名成功', { time: 1200 }, function () {
                            disk.loadFolder(state.currentFolderId);
                        });
                    } else {
                        KD.notifyError(res.msg);
                    }
                    layer.close(index);
                });
            });
        } else if (action === 'password') {
            if (item.type === 'file') {
                openPasswordDialog(item.id);
            }
        } else if (action === 'delete') {
            if (item.type === 'folder') disk.deleteItem('folder', item.id);
            else disk.deleteItem('file', item.id, item.hash);
        } else if (action === 'toggle_hide') {
            disk.toggleHide(item.id, null, true);
        } else if (action === 'move' || action === 'copy') {
            moveOrCopyItem(action, item);
        }
    }

    function openFolderSelector(callback) {
        KD.folderSelector.open(
            { endpoint: "../ajax.php", buttonClass: "btn btn-xs btn-default pull-right" },
            callback
        );
    }

    disk.openFolderSelector = openFolderSelector;
    disk.showContextMenu = showContextMenu;
    disk.quickAction = quickAction;
    disk.menuAction = menuAction;
})(window, window.jQuery);
