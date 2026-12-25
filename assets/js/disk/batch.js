(function (window, document, $) {
    'use strict';

    const disk = window.KD.disk;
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
            layer.msg('该操作需要先选择一个文件', { icon: 2 });
            return null;
        }
        return items[0];
    }

    function updateBatchActions() {
        const items = selectedDriveItems();
        $('#batch-actions').hide();
        $('#selection-action-bar').prop('hidden', items.length === 0);
        $('#selected-item-count').text(items.length);
    }

    function shareSelectedItems() {
        const item = selectedSingleFile();
        if (!item) return;
        $.post('../ajax.php?act=get_file_share_info', { file_id: item.id }, function (res) {
            if (res.code !== 0) {
                layer.msg(res.msg || '获取分享链接失败', { icon: 2 });
                return;
            }
            disk.copyDriveText(res.data.share_link, function () {
                layer.msg('分享链接已复制', { icon: 1, time: 1600 });
            });
        }, 'json');
    }

    function downloadSelectedItems() {
        const items = selectedDriveItems();
        if (!items.length) return;
        if (items.some(function (item) { return item.type !== 'file'; })) {
            layer.msg('下载仅支持文件，请取消文件夹选择后重试', { icon: 2 });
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
                '<button type="button" onclick="renameSelectedFile()"><i class="fa fa-edit"></i>重命名</button>' +
                '<button type="button" onclick="editSelectedFileAnnouncement()"><i class="fa fa-bullhorn"></i>编辑文件公告</button>' +
                '</div>'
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
        $.post('../ajax.php?act=get_file_share_info', { file_id: item.id }, function (res) {
            if (res.code !== 0) {
                layer.msg(res.msg || '读取文件公告失败', { icon: 2 });
                return;
            }
            const data = res.data;
            const notice = $('<div>').text(data.share_notice || '').html();
            layer.open({
                type: 1,
                title: '编辑文件公告',
                area: ['min(92vw,560px)', 'auto'],
                content: '<div style="padding:18px">' +
                    '<p style="color:#718096;font-size:13px">公告会显示在该文件的分享页面。</p>' +
                    '<textarea id="file-share-notice" class="form-control" rows="7" maxlength="20000" placeholder="输入文件公告（支持 HTML 标签）">' +
                    notice +
                    '</textarea></div>',
                btn: ['保存', '取消'],
                yes: function (index) {
                    $.post('../ajax.php?act=set_file_share', {
                        file_id: item.id,
                        share_type: data.share_type,
                        share_notice: $('#file-share-notice').val(),
                        direct_share_enabled: data.direct_share_enabled,
                        normal_share_enabled: data.normal_share_enabled,
                        share_expiry: 'keep'
                    }, function (saveRes) {
                        if (saveRes.code === 0) {
                            layer.close(index);
                            layer.msg('文件公告已保存', { icon: 1 });
                        } else {
                            layer.msg(saveRes.msg || '保存失败', { icon: 2 });
                        }
                    }, 'json');
                }
            });
        }, 'json');
    }

    function batchAction(action) {
        const folderIds = [];
        const fileIds = [];
        $('.item-checkbox:checked').each(function () {
            const type = $(this).data('type');
            const id = $(this).data('id');
            if (type == 'folder') folderIds.push(id);
            else fileIds.push(id);
        });
        if (folderIds.length === 0 && fileIds.length === 0) {
            layer.msg('请选择要操作的项目', { icon: 2 });
            return;
        }
        if (action == 'delete') {
            layer.confirm('确定要删除选中的 ' + (folderIds.length + fileIds.length) + ' 项吗？', { icon: 3 }, function (index) {
                const loadIndex = layer.load(1);
                $.post('../ajax.php?act=batch_delete', { folder_ids: folderIds, file_ids: fileIds }, function (res) {
                    layer.close(loadIndex);
                    if (res.code == 0) {
                        layer.msg('删除成功', { icon: 1, time: 1400 }, function () {
                            disk.loadFolder(state.currentFolderId);
                            $('#check-all').prop('checked', false);
                            updateBatchActions();
                        });
                    } else {
                        layer.msg(res.msg, { icon: 2 });
                    }
                }, 'json');
                layer.close(index);
            });
            return;
        }
        if (action == 'move' || action == 'copy') {
            disk.openFolderSelector(function (targetId) {
                const loadIndex = layer.load(1);
                const act = action == 'move' ? 'move' : 'batch_copy';
                if (action == 'copy' && folderIds.length > 0) {
                    layer.msg('暂不支持复制文件夹，仅复制文件', { icon: 2 });
                    if (fileIds.length === 0) {
                        layer.close(loadIndex);
                        return;
                    }
                }
                const data = { target_id: targetId, file_ids: fileIds };
                if (action == 'move') {
                    data.folder_ids = folderIds;
                }
                $.post('../ajax.php?act=' + act, data, function (res) {
                    layer.close(loadIndex);
                    if (res.code == 0) {
                        layer.msg('操作成功', { icon: 1, time: 1400 }, function () {
                            disk.loadFolder(state.currentFolderId);
                            $('#check-all').prop('checked', false);
                            updateBatchActions();
                        });
                    } else {
                        layer.msg(res.msg, { icon: 2 });
                    }
                }, 'json');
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

    window.selectedDriveItems = selectedDriveItems;
    window.selectedSingleFile = selectedSingleFile;
    window.updateBatchActions = updateBatchActions;
    window.shareSelectedItems = shareSelectedItems;
    window.downloadSelectedItems = downloadSelectedItems;
    window.openSelectedMoreActions = openSelectedMoreActions;
    window.renameSelectedFile = renameSelectedFile;
    window.editSelectedFileAnnouncement = editSelectedFileAnnouncement;
    window.batchAction = batchAction;
})(window, document, window.jQuery);
