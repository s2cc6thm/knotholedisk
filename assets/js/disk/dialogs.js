(function (window, document, $) {
    'use strict';

    const KD = window.KD || {};
    const disk = KD.disk;
    const state = disk.state;

    function handleManageDialogKeydown(event) {
        if (event.key === 'Escape') {
            closeManageDialog();
        }
    }

    function closeManageDialog() {
        const dialog = document.getElementById('drive-manage-dialog');
        if (!dialog) return;
        dialog.hidden = true;
        document.removeEventListener('keydown', handleManageDialogKeydown);
    }

    function createManageItem(item) {
        let el;
        if (item.href) {
            el = document.createElement('a');
            el.href = item.href;
            el.target = '_blank';
            el.rel = 'noopener';
            el.addEventListener('click', closeManageDialog);
        } else {
            el = document.createElement('button');
            el.type = 'button';
            el.addEventListener('click', function () {
                closeManageDialog();
                item.run();
            });
        }
        el.className = 'drive-manage-item' + (item.danger ? ' danger' : '');
        el.setAttribute('data-action', item.key);
        const iconHtml = '<span class="drive-manage-item-icon"><i class="fa ' + item.icon + '"></i></span>';
        const labelHtml = '<span class="drive-manage-item-body">' +
            '<strong>' + disk.escapeHtml(item.label) + '</strong>' +
            '<small>' + disk.escapeHtml(item.desc) + '</small>' +
            '</span>';
        el.innerHTML = iconHtml + labelHtml + '<i class="fa fa-angle-right drive-manage-item-arrow"></i>';
        return el;
    }

    function buildManageActions(isFolder, id, name, hash, isHidden, isPaid) {
        if (isFolder) {
            return [
                {
                    key: 'rename',
                    icon: 'fa-edit',
                    label: '重命名',
                    desc: '修改文件夹名称',
                    run: function () { promptRename('folder', id, name); }
                },
                {
                    key: 'share',
                    icon: 'fa-share-alt',
                    label: '分享设置',
                    desc: '配置分享链接与访问权限',
                    run: function () { disk.openShareSettings(id); }
                },
                {
                    key: 'delete',
                    icon: 'fa-trash',
                    label: '删除',
                    desc: '移入回收站',
                    danger: true,
                    run: function () { disk.deleteItem('folder', id); }
                }
            ];
        }

        const hideAction = isPaid
            ? {
                key: 'hide',
                icon: 'fa-lock',
                label: '已隐藏（付费文件）',
                desc: '付费文件不在文件广场展示，取消付费后可恢复显示',
                run: function () { KD.notifySuccess('付费文件默认为隐藏状态，请先取消付费'); }
            }
            : {
                key: 'hide',
                icon: isHidden ? 'fa-eye' : 'fa-eye-slash',
                label: isHidden ? '显示文件' : '隐藏文件',
                desc: isHidden ? '当前已隐藏，点击后在列表中显示' : '当前显示中，点击后在列表中隐藏',
                run: function () { disk.toggleHide(id, null, true); }
            };

        return [
            {
                key: 'view',
                icon: 'fa-eye',
                label: '查看文件',
                desc: '在新窗口打开文件查看页',
                href: '../file.php?hash=' + encodeURIComponent(hash || '') + '&from=disk'
            },
            hideAction,
            {
                key: 'delete',
                icon: 'fa-trash',
                label: '删除',
                desc: '移入回收站',
                danger: true,
                run: function () { disk.deleteItem('file', id, hash); }
            }
        ];
    }

    function manageItem(type, id, name, hash, hide, pay) {
        const dialog = document.getElementById('drive-manage-dialog');
        const list = document.getElementById('drive-manage-list');
        const title = document.getElementById('drive-manage-title');
        const nameEl = document.getElementById('drive-manage-name');
        const icon = document.getElementById('drive-manage-icon');
        const stateEl = document.getElementById('drive-manage-state');
        if (!dialog || !list) return;

        const isFolder = type === 'folder';
        const isPaid = Number(pay) === 1;
        const isHidden = Number(hide) === 1 || isPaid;

        title.textContent = isFolder ? '管理文件夹' : '管理文件';
        nameEl.textContent = name || '';
        icon.innerHTML = isFolder ? '<i class="fa fa-folder-open-o"></i>' : '<i class="fa fa-file-o"></i>';

        if (stateEl) {
            if (isFolder) {
                stateEl.hidden = true;
                stateEl.className = 'drive-manage-state';
                stateEl.textContent = '';
            } else {
                stateEl.hidden = false;
                stateEl.className = 'drive-manage-state ' + (isHidden ? 'is-hidden' : 'is-visible');
                stateEl.innerHTML = '<i class="fa ' + (isHidden ? 'fa-eye-slash' : 'fa-eye') + '"></i>' +
                    (isHidden ? '已隐藏' : '显示中');
            }
        }

        const items = buildManageActions(isFolder, id, name, hash, isHidden, isPaid);
        list.innerHTML = '';
        items.forEach(function (item) {
            list.appendChild(createManageItem(item));
        });
        dialog.hidden = false;
        document.addEventListener('keydown', handleManageDialogKeydown);
    }

    function promptRename(type, id, name) {
        layer.closeAll('page');
        layer.prompt({ title: '重命名', value: name }, function (value, index) {
            const act = type === 'folder' ? 'rename' : 'rename_file';
            const data = type === 'folder'
                ? { folder_id: id, new_name: value }
                : { file_id: id, new_name: value };
            KD.postJson('../ajax.php?act=' + act, data).done(function (res) {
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
    }

    function openAddFileDialog() {
        const dialog = document.getElementById('add-file-dialog');
        if (!dialog) return;
        dialog.hidden = false;
        document.body.style.overflow = 'hidden';
        const closeBtn = dialog.querySelector('.drive-dialog-close');
        if (closeBtn) closeBtn.focus();
    }

    function closeAddFileDialog() {
        const dialog = document.getElementById('add-file-dialog');
        if (!dialog) return;
        dialog.hidden = true;
        document.body.style.overflow = '';
    }

    function openUploadPage() {
        closeAddFileDialog();
        window.location.href = '../upload.php?folder_id=' + encodeURIComponent(state.currentFolderId);
    }

    function createFolderFromDialog() {
        closeAddFileDialog();
        disk.createFolder();
    }

    function openTransferFromDialog() {
        closeAddFileDialog();
        disk.openTransferModal();
    }

    document.addEventListener('keydown', function (event) {
        const dialog = document.getElementById('add-file-dialog');
        if (event.key === 'Escape' && dialog && !dialog.hidden) {
            closeAddFileDialog();
        }
    });

    disk.closeManageDialog = closeManageDialog;
    disk.manageItem = manageItem;
    disk.promptRename = promptRename;
    disk.openAddFileDialog = openAddFileDialog;
    disk.closeAddFileDialog = closeAddFileDialog;
    disk.openUploadPage = openUploadPage;
    disk.createFolderFromDialog = createFolderFromDialog;
    disk.openTransferFromDialog = openTransferFromDialog;
})(window, document, window.jQuery);
