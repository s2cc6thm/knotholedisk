(function (window, document, $) {
    'use strict';

    const KD = window.KD || {};
    const disk = KD.disk;
    const state = disk.state;

    function selectedDriveItems() {
        const items = [];
        $('.item-checkbox[data-id]:checked').each(function () {
            const box = $(this);
            items.push({
                type: String(box.data('type')),
                id: Number(box.data('id')),
                hash: String(box.data('hash') || ''),
                name: box.closest('tr').find('.name-text').text().trim()
            });
        });
        return items;
    }

    function selectedSingleFile() {
        const items = selectedDriveItems();
        if (items.length !== 1 || items[0].type !== 'file') {
            KD.notifyError('该操作需要先选择一个文件');
            return null;
        }
        return items[0];
    }

    function updateBatchActions() {
        const items = selectedDriveItems();
        const boxes = $('.item-checkbox[data-id]');
        const selectedCount = boxes.filter(':checked').length;
        $('#check-all')
            .prop('checked', boxes.length > 0 && selectedCount === boxes.length)
            .prop('indeterminate', selectedCount > 0 && selectedCount < boxes.length);
        $('#batch-actions').hide();
        $('#selection-action-bar').prop('hidden', items.length === 0);
        $('#selected-item-count').text(items.length);
    }

    function shareSelectedItems() {
        const item = selectedSingleFile();
        if (!item) return;
        KD.postJson('../ajax.php?act=get_file_share_info', { file_id: item.id }).done(function (res) {
            if (res.code !== 0) {
                KD.notifyError(res.msg || '获取分享链接失败');
                return;
            }
            disk.copyDriveText(res.data.share_link, function () {
                KD.notifySuccess('分享链接已复制', { time: 1600 });
            });
        });
    }

    function downloadSelectedItems() {
        const items = selectedDriveItems();
        if (!items.length) return;
        if (items.some(function (item) { return item.type !== 'file'; })) {
            KD.notifyError('下载仅支持文件，请取消文件夹选择后重试');
            return;
        }
        items.forEach(function (item) {
            window.open('../down.php?hash=' + encodeURIComponent(item.hash), '_blank');
        });
    }

    function openSelectedMoreActions() {
        const item = selectedSingleFile();
        if (!item) return;
        layer.open({
            type: 1,
            title: '更多操作',
            area: ['300px', 'auto'],
            shadeClose: true,
            content: '<div class="drive-more-menu">' +
                '<button type="button" data-more-action="rename">' +
                '<i class="fa fa-edit"></i>重命名</button>' +
                '<button type="button" data-more-action="announcement">' +
                '<i class="fa fa-bullhorn"></i>编辑文件公告</button>' +
                '</div>',
            success: function (layero) {
                layero.on('click', '[data-more-action]', function () {
                    const action = $(this).attr('data-more-action');
                    if (action === 'rename') {
                        renameSelectedFile();
                    } else if (action === 'announcement') {
                        editSelectedFileAnnouncement();
                    }
                });
            }
        });
    }

    function renameSelectedFile() {
        const item = selectedSingleFile();
        if (!item) return;
        layer.closeAll();
        disk.promptRename('file', item.id, item.name);
    }

    function editSelectedFileAnnouncement() {
        const item = selectedSingleFile();
        if (!item) return;
        KD.postJson('../ajax.php?act=get_file_share_info', { file_id: item.id }).done(function (res) {
            if (res.code !== 0) {
                KD.notifyError(res.msg || '读取文件公告失败');
                return;
            }
            const data = res.data;
            const notice = disk.escapeHtml(data.share_notice || '');
            layer.open({
                type: 1,
                title: '编辑文件公告',
                area: ['min(92vw,560px)', 'auto'],
                content: '<div style="padding:18px">' +
                    '<p style="color:#718096;font-size:13px">公告会显示在该文件的分享页面。</p>' +
                    '<textarea id="file-share-notice" class="form-control" rows="7" maxlength="20000" ' +
                    'placeholder="输入文件公告（支持 HTML 标签）">' +
                    notice +
                    '</textarea></div>',
                btn: ['保存', '取消'],
                yes: function (index) {
                    KD.postJson('../ajax.php?act=set_file_share', {
                        file_id: item.id,
                        share_type: data.share_type,
                        share_notice: $('#file-share-notice').val(),
                        direct_share_enabled: data.direct_share_enabled,
                        normal_share_enabled: data.normal_share_enabled,
                        share_expiry: 'keep'
                    }).done(function (saveRes) {
                        if (saveRes.code === 0) {
                            layer.close(index);
                            KD.notifySuccess('文件公告已保存');
                        } else {
                            KD.notifyError(saveRes.msg || '保存失败');
                        }
                    });
                }
            });
        });
    }

    function batchAction(action) {
        const folderIds = [];
        const fileIds = [];
        $('.item-checkbox:checked').each(function () {
            const type = $(this).data('type');
            const id = $(this).data('id');
            if (type === 'folder') folderIds.push(id);
            else fileIds.push(id);
        });
        if (folderIds.length === 0 && fileIds.length === 0) {
            KD.notifyError('请选择要操作的项目');
            return;
        }
        if (action === 'delete') {
            const total = folderIds.length + fileIds.length;
            layer.confirm('确定要删除选中的 ' + total + ' 项吗？', { icon: 3 }, function (index) {
                const loadIndex = layer.load(1);
                KD.postJson('../ajax.php?act=batch_delete', {
                    folder_ids: folderIds,
                    file_ids: fileIds
                }).done(function (res) {
                    layer.close(loadIndex);
                    if (res.code === 0) {
                        KD.notifySuccess('删除成功', { time: 1400 }, function () {
                            disk.loadFolder(state.currentFolderId);
                            $('#check-all').prop('checked', false);
                            updateBatchActions();
                        });
                    } else {
                        KD.notifyError(res.msg);
                    }
                });
                layer.close(index);
            });
            return;
        }
        if (action === 'move' || action === 'copy') {
            disk.openFolderSelector(function (targetId) {
                const loadIndex = layer.load(1);
                const act = action === 'move' ? 'move' : 'batch_copy';
                if (action === 'copy' && folderIds.length > 0) {
                    KD.notifyError('暂不支持复制文件夹，仅复制文件');
                    if (fileIds.length === 0) {
                        layer.close(loadIndex);
                        return;
                    }
                }
                const data = { target_id: targetId, file_ids: fileIds };
                if (action === 'move') {
                    data.folder_ids = folderIds;
                }
                KD.postJson('../ajax.php?act=' + act, data).done(function (res) {
                    layer.close(loadIndex);
                    if (res.code === 0) {
                        KD.notifySuccess('操作成功', { time: 1400 }, function () {
                            disk.loadFolder(state.currentFolderId);
                            $('#check-all').prop('checked', false);
                            updateBatchActions();
                        });
                    } else {
                        KD.notifyError(res.msg);
                    }
                });
            });
        }
    }

    $(document).ready(function () {
        disk.loadFolder(state.currentFolderId);

        $(document).on('click', function () {
            $('#context-menu').hide();
        });

        $('#check-all').change(function () {
            $('.item-checkbox').prop('checked', $(this).prop('checked'));
            updateBatchActions();
        });

        $(document).on('change', '.item-checkbox', function () {
            updateBatchActions();
        });

        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('open_upload') === '1') {
            window.location.href = '../upload.php?folder_id=' + encodeURIComponent(state.currentFolderId);
        }
    });

    disk.selectedDriveItems = selectedDriveItems;
    disk.selectedSingleFile = selectedSingleFile;
    disk.updateBatchActions = updateBatchActions;
    disk.batchAction = batchAction;
    disk.shareSelectedItems = shareSelectedItems;
    disk.downloadSelectedItems = downloadSelectedItems;
    disk.openSelectedMoreActions = openSelectedMoreActions;
    disk.renameSelectedFile = renameSelectedFile;
    disk.editSelectedFileAnnouncement = editSelectedFileAnnouncement;
})(window, document, window.jQuery);
