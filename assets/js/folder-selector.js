(function (window, document, $) {
    'use strict';

    const KD = window.KD = window.KD || {};
    let activeLayer = null;

    function renderTree(folderId, folders, buttonClass) {
        const currentId = KD.escapeAttr(folderId);
        let html = '<div class="folder-tree-item" data-folder-id="' + currentId + '">' +
            '<i class="fa fa-folder-open"></i> . (当前文件夹)' +
            '</div>';
        if (Array.isArray(folders)) {
            folders.forEach(function (folder) {
                const childId = KD.escapeAttr(folder.folder_id);
                const childName = KD.escapeHtml(folder.name);
                html += '<div class="folder-tree-item" data-folder-id="' + childId + '" data-fs-enter="1">' +
                    '<i class="fa fa-folder"></i> ' + childName +
                    '<button type="button" class="' + KD.escapeAttr(buttonClass) + '" ' +
                    'data-fs-action="enter" data-folder-id="' + childId + '">进入</button>' +
                    '</div>';
            });
        }
        return html;
    }

    function layerContent() {
        const $content = activeLayer ? activeLayer : $('.layui-layer-content').last();
        return $content && $content.length ? $content : $(document);
    }

    function parsePath(res) {
        let pathStr = '/';
        let parentId = 0;
        if (Array.isArray(res.path) && res.path.length > 0) {
            pathStr = '';
            res.path.forEach(function (part) {
                pathStr += '/' + (part.name || '');
            });
            const current = res.path[res.path.length - 1];
            parentId = Number(current.parent_id) || 0;
        }
        return { pathStr: pathStr, parentId: parentId };
    }

    function selectItem(folderId, element) {
        layerContent().find('.folder-tree-item').removeClass('selected');
        $(element).addClass('selected');
    }

    function open(options, callback) {
        const endpoint = options.endpoint || 'ajax.php';
        const buttonClass = options.buttonClass || 'cb-btn cb-btn-alt-secondary cb-btn-sm';
        let selectedFolderId = null;
        let currentParentId = 0;

        function load(folderId, $scope) {
            currentParentId = 0;
            KD.getJson(endpoint, { act: 'list', parent_id: folderId }).done(function (res) {
                if (Number(res.code) !== 0) {
                    $scope.find('#fs-tree').html('<div class="text-danger">加载失败</div>');
                    return;
                }
                const parsed = parsePath(res);
                currentParentId = parsed.parentId;
                $scope.find('#fs-current-path').text(parsed.pathStr);
                $scope.find('#fs-tree').html(renderTree(folderId, res.folders, buttonClass));
            }).fail(function () {
                $scope.find('#fs-tree').html('<div class="text-danger">加载失败</div>');
            });
        }

        layer.open({
            type: 1,
            title: '选择目标文件夹',
            area: ['300px', '400px'],
            content: $('#folder-selector-tpl').html(),
            btn: ['确定', '取消'],
            success: function (layero) {
                activeLayer = layero;
                layero.on('click', '[data-folder-nav]', function (event) {
                    event.preventDefault();
                    const mode = $(this).attr('data-folder-nav');
                    load(mode === 'parent' ? currentParentId : 0, layero);
                });
                layero.on('click', '[data-fs-action="enter"]', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    const targetId = Number($(this).attr('data-folder-id')) || 0;
                    load(targetId, layero);
                });
                layero.on('click', '.folder-tree-item', function () {
                    layero.find('.folder-tree-item').removeClass('selected');
                    $(this).addClass('selected');
                    selectedFolderId = Number($(this).attr('data-folder-id')) || 0;
                    selectItem(selectedFolderId, this);
                });
                layero.on('dblclick', '.folder-tree-item[data-fs-enter="1"]', function () {
                    const targetId = Number($(this).attr('data-folder-id')) || 0;
                    load(targetId, layero);
                });
                load(0, layero);
            },
            end: function () {
                activeLayer = null;
            },
            yes: function (index) {
                if (selectedFolderId === null) {
                    KD.notifyError('请选择一个文件夹');
                    return;
                }
                callback(selectedFolderId);
                layer.close(index);
            }
        });
    }

    KD.folderSelector = {
        open: open,
        selectItem: selectItem
    };
})(window, document, window.jQuery);
