(function (window, document, $) {
    'use strict';
    let fsCurrentFolderId = 0;
    let fsCurrentParentId = 0;
    let fsSelectedFolderId = null;
    window.fsCurrentFolderId = fsCurrentFolderId; window.fsCurrentParentId = fsCurrentParentId; window.fsSelectedFolderId = fsSelectedFolderId;
    function failLoading(loadIndex, message) { layer.close(loadIndex); layer.msg(message, { icon: 2 }); }
    function set_file_price() {
        layer.open({
            type: 1,
            title: '付费查看设置',
            area: ['min(92vw, 440px)', 'auto'],
            content: '<div style="padding:20px"><label for="file-price-input" style="display:block;margin-bottom:8px;font-size:13px;font-weight:600;color:var(--cb-text,#3e444a)">付费金额（元）</label><input type="number" id="file-price-input" class="form-control" min="0" max="999999.99" step="0.01" value="' + window.FILE_PAY_PRICE + '" placeholder="例如 9.90"><p style="margin:8px 0 0;font-size:12px;color:var(--cb-muted,#6c757d)">填 0 表示取消付费查看；开启后查看和下载需先付费，文件会自动隐藏且不在文件广场展示。</p></div>',
            btn: ['保存', '取消'],
            yes: function (index) {
                const raw = $.trim($('#file-price-input').val());
                const price = Number(raw);
                if (raw === '' || !isFinite(price) || price < 0 || price > 999999.99) {
                    layer.msg('请输入 0 到 999999.99 之间的金额', { icon: 2 });
                    return;
                }
                const loadIndex = layer.load(2);
                $.post('ajax.php?act=setFilePrice', { hash: $('#hash').val(), price: price.toFixed(2), csrf_token: $('#csrf_token').val() }, function (res) {
                    layer.close(loadIndex);
                    if (res.code === 0) {
                        layer.close(index);
                        layer.msg(res.msg, { icon: 1, time: 1400 }, function () { location.reload(); });
                    } else {
                        layer.msg(res.msg, { icon: 2 });
                    }
                }, 'json').fail(function () {
                    failLoading(loadIndex, '保存失败，请检查网络后重试');
                });
            }
        });
    }
    function delete_confirm() {
        const hash = $('#hash').val();
        const csrf_token = $('#csrf_token').val();
        const confirmobj = layer.confirm('删除文件后不可恢复，确定删除吗？', {
            btn: ['确定', '取消'], icon: 0
        }, function () {
            const ii = layer.load(2);
            $.ajax({
                type: 'POST',
                url: 'ajax.php?act=deleteFile',
                data: { hash: hash, csrf_token: csrf_token },
                dataType: 'json',
                success: function (data) {
                    layer.close(ii);
                    if (data.code == 0) {
                        layer.close(confirmobj);
                        layer.msg('删除成功', { icon: 1, time: 1400 }, function () { window.location.href = window.fileManagerReturnUrl || './?m=mine'; });
                    } else {
                        layer.close(confirmobj);
                        layer.msg(data.msg, { icon: 2 });
                    }
                },
                error: function () {
                    layer.close(ii);
                    layer.msg('服务器错误', { icon: 2 });
                }
            });
        }, function () {
            layer.close(confirmobj);
        });
    }
    function rename_file(id, name) {
        layer.prompt({ title: '重命名文件', value: name }, function (value, index) {
            const loadIndex = layer.load(2);
            $.post('ajax.php?act=rename_file', { file_id: id, new_name: value }, function (res) {
                layer.close(loadIndex);
                if (res.code == 0) {
                    layer.msg('重命名成功', { icon: 1, time: 1200 }, function () {
                        location.reload();
                    });
                } else {
                    layer.msg(res.msg, { icon: 2 });
                }
                layer.close(index);
            }, 'json').fail(function () {
                failLoading(loadIndex, '请求失败，请检查网络');
            });
        });
    }
    function set_password(id) {
        const loadIndex = layer.load(2);
        $.post('ajax.php?act=get_password', { file_id: id }, function (res) {
            layer.close(loadIndex);
            let oldPwdVal = '';
            if (res.code == 0 && res.password) {
                oldPwdVal = res.password;
            }
            layer.open({
                type: 1,
                title: '设置/修改密码',
                content: '<div style="padding:20px"><input type="text" id="old_pwd" class="form-control" placeholder="原密码(若无留空)" value="' + oldPwdVal + '"><br><input type="password" id="new_pwd" class="form-control" placeholder="新密码(留空则清除)"></div>',
                btn: ['确定', '取消'],
                yes: function (index) {
                    const oldPwd = $('#old_pwd').val();
                    const newPwd = $('#new_pwd').val();
                    const saveLoadIndex = layer.load(2);
                    $.post('ajax.php?act=set_password', { file_id: id, password: newPwd, old_password: oldPwd }, function (saveRes) {
                        layer.close(saveLoadIndex);
                        if (saveRes.code == 0) {
                            layer.close(index);
                            layer.msg('密码设置成功', { icon: 1, time: 1200 });
                        } else {
                            layer.msg(saveRes.msg, { icon: 2 });
                        }
                    }, 'json').fail(function () {
                        failLoading(saveLoadIndex, '请求失败，请检查网络');
                    });
                }
            });
        }, 'json').fail(function () {
            failLoading(loadIndex, '请求失败，请检查网络');
        });
    }
    function open_share_settings_from_link(id) {
        const managerTab = document.querySelector('.file-tab[data-tab="manager"]');
        if (managerTab) managerTab.click();
        set_file_share(id);
    }
    function set_file_share(id) {
        const loadIndex = layer.load(2);
        $.post('ajax.php?act=get_file_share_info', { file_id: id }, function (res) {
            layer.close(loadIndex);
            if (res.code != 0) { layer.msg(res.msg, { icon: 2 }); return; }
            const data = res.data;
            const isMobile = window.innerWidth <= 768;
            const esc = function (value) { return $('<div>').text(value || '').html(); };
            const hasExpiry = !!data.share_expires_at;
            const expiryText = hasExpiry ? data.share_expires_at : '永久有效';
            const html = '<style>' +
                '.share-setting-box{padding:20px;max-height:calc(100vh - 160px);max-height:calc(100dvh - 160px);overflow-y:auto}.share-setting-tip{margin:0 0 16px;color:var(--cb-muted,#6c757d);font-size:13px;line-height:1.6}.share-switch-row{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0;border-bottom:1px solid var(--cb-border,#e4e7ed)}.share-switch-row:last-of-type{border-bottom:0}.share-switch-title{font-weight:600;color:var(--cb-heading,#1f2327)}.share-switch-sub{font-size:12px;color:var(--cb-muted,#6c757d);margin-top:4px}.share-pill{position:relative;width:48px;height:28px;margin:0;flex:none}.share-pill input{opacity:0;width:0;height:0}.share-pill span{position:absolute;inset:0;background:#cbd5e1;border-radius:999px;cursor:pointer;transition:.2s}.share-pill span:before{content:"";position:absolute;width:22px;height:22px;left:3px;top:3px;background:#fff;border-radius:50%;box-shadow:0 1px 3px rgba(0,0,0,.2);transition:.2s}.share-pill input:checked + span{background:#0284c7}.share-pill input:checked + span:before{transform:translateX(20px)}.share-links-preview{margin:16px 0;padding:12px 14px;border:1px solid var(--cb-border,#e4e7ed);border-radius:8px;background:var(--cb-light-bg,#f6f7f9);font-size:12px;color:var(--cb-muted,#6c757d);word-break:break-all}.share-option-section{margin-top:16px;padding:16px;border:1px solid var(--cb-border,#e4e7ed);border-radius:8px;background:var(--cb-light-bg,#f6f7f9)}.share-option-heading{display:flex;align-items:center;gap:8px;margin:0 0 10px;color:var(--cb-heading,#1f2327);font-size:14px;font-weight:600}.share-option-heading i{color:#0284c7;font-size:14px}.share-option-help{margin:8px 0 0;color:var(--cb-muted,#6c757d);font-size:12px;line-height:1.5}.share-notice-input{width:100%;min-height:96px;padding:10px 12px;resize:vertical;border:1px solid var(--cb-border-strong,#d8dde5);border-radius:6px;background:var(--cb-surface,#fff);color:var(--cb-heading,#1f2327);font-size:13px;line-height:1.6}.share-notice-input:focus{border-color:#0284c7;outline:0;box-shadow:0 0 0 3px rgba(2,132,199,.16)}' +
                '</style><div class="share-setting-box">' +
                '<p class="share-setting-tip">关闭两项后，直链、普通分享链接、文件广场和转存都会立即失效；文件仍只在您的网盘中保留。</p>' +
                '<div class="share-switch-row"><div><div class="share-switch-title">打开直链</div><div class="share-switch-sub">用于 file.php、查看、下载和播放器链接</div></div><label class="share-pill"><input id="direct_share_enabled" type="checkbox" ' + (parseInt(data.direct_share_enabled, 10) ? 'checked' : '') + '><span></span></label></div>' +
                '<div class="share-switch-row"><div><div class="share-switch-title">打开普通链接</div><div class="share-switch-sub">用于带分享页、公告和密码验证的链接</div></div><label class="share-pill"><input id="normal_share_enabled" type="checkbox" ' + (parseInt(data.normal_share_enabled, 10) ? 'checked' : '') + '><span></span></label></div>' +
                '<section class="share-option-section"><h3 class="share-option-heading"><i class="fa fa-clock-o"></i>分享链接时效</h3><select id="share_expiry" class="share-expiry-select">' + (hasExpiry ? '<option value="keep">保持至 ' + esc(expiryText) + '</option>' : '') + '<option value="permanent">永久有效</option><option value="7d">7 天后失效</option><option value="30d">30 天后失效</option></select><p class="share-option-help">设置链接自动失效时间，到期后访客将无法访问。</p></section>' +
                '<div class="share-links-preview"><div>普通链接：' + esc(data.share_link || '开启普通链接并保存后生成') + '</div><div style="margin-top:6px">直链：' + esc(data.direct_link) + '</div></div>' +
                '<section class="share-option-section"><h3 class="share-option-heading"><i class="fa fa-bullhorn"></i>分享公告</h3><textarea id="share_notice" class="share-notice-input" rows="4" placeholder="输入公告内容；支持 HTML，留空则不显示">' + esc(data.share_notice) + '</textarea><p class="share-option-help">公告会显示在分享页面，可添加文字或 HTML 内容。</p></section></div>';
            layer.open({
                type: 1, title: '分享链接设置', area: isMobile ? ['92%', 'auto'] : ['540px', 'auto'], maxHeight: isMobile ? '85vh' : '80vh', content: html,
                btn: ['保存设置', '取消'], btnAlign: isMobile ? 'c' : 'r',
                success: function (layero) {
                    if (window.cbInitSelects) {
                        window.cbInitSelects(layero[0]);
                    }
                },
                yes: function (index) {
                    const directEnabled = $('#direct_share_enabled').prop('checked') ? 1 : 0;
                    const normalEnabled = $('#normal_share_enabled').prop('checked') ? 1 : 0;
                    if (!directEnabled && !normalEnabled && !confirm('关闭后所有公开链接、文件广场展示和转存都会立即失效，仍要继续吗？')) return;
                    const saveLoadIndex = layer.load(2);
                    $.post('ajax.php?act=set_file_share', {
                        file_id: id, share_notice: $('#share_notice').val(), direct_share_enabled: directEnabled,
                        normal_share_enabled: normalEnabled, share_expiry: $('#share_expiry').val()
                    }, function (saveRes) {
                        layer.close(saveLoadIndex);
                        if (saveRes.code == 0) {
                            layer.close(index);
                            layer.msg('分享设置已保存', { icon: 1, time: 1200 }, function () { location.reload(); });
                        } else {
                            layer.msg(saveRes.msg, { icon: 2 });
                        }
                    }, 'json').fail(function () { failLoading(saveLoadIndex, '请求失败，请检查网络'); });
                }
            });
        }, 'json').fail(function () { failLoading(loadIndex, '请求失败，请检查网络'); });
    }
    function toggle_hide(id) {
        const csrf_token = $('#csrf_token').val();
        const loadIndex = layer.load(2);
        $.post('ajax.php?act=toggle_hide', { id: id, csrf_token: csrf_token }, function (res) {
            layer.close(loadIndex);
            if (res.code == 0) {
                layer.msg(res.hide == 1 ? '文件已隐藏' : '文件已显示', { icon: 1, time: 1200 }, function () {
                    location.reload();
                });
            } else {
                layer.msg(res.msg, { icon: 2 });
            }
        }, 'json').fail(function () {
            failLoading(loadIndex, '请求失败，请检查网络');
        });
    }
    function move_file(id) {
        openFolderSelector(function (targetId) {
            const loadIndex = layer.load(2);
            $.post('ajax.php?act=move', { target_id: targetId, file_ids: [id] }, function (res) {
                layer.close(loadIndex);
                if (res.code == 0) {
                    layer.msg('移动成功', { icon: 1, time: 1200 }, function () {
                        location.reload();
                    });
                } else {
                    layer.msg(res.msg, { icon: 2 });
                }
            }, 'json').fail(function () {
                failLoading(loadIndex, '请求失败，请检查网络');
            });
        });
    }
    function copy_file(id) {
        openFolderSelector(function (targetId) {
            const loadIndex = layer.load(2);
            $.post('ajax.php?act=batch_copy', { file_ids: [id], target_id: targetId }, function (res) {
                layer.close(loadIndex);
                if (res.code == 0) {
                    layer.msg('复制成功', { icon: 1, time: 1200 });
                } else {
                    layer.msg(res.msg, { icon: 2 });
                }
            }, 'json').fail(function () {
                failLoading(loadIndex, '请求失败，请检查网络');
            });
        });
    }
    function openFolderSelector(callback) {
        fsSelectedFolderId = null;
        window.fsSelectedFolderId = null;
        fsCurrentFolderId = 0;
        window.fsCurrentFolderId = 0;
        layer.open({
            type: 1,
            title: '选择目标文件夹',
            area: ['300px', '400px'],
            content: $('#folder-selector-tpl').html(),
            btn: ['确定', '取消'],
            success: function () {
                loadSelectorFolder(0);
            },
            yes: function (index) {
                if (fsSelectedFolderId === null) {
                    layer.msg('请选择一个文件夹', { icon: 2 });
                    return;
                }
                callback(fsSelectedFolderId);
                layer.close(index);
            }
        });
    }
    function loadSelectorFolder(folderId) {
        fsCurrentFolderId = folderId;
        window.fsCurrentFolderId = folderId;
        const $container = $('.layui-layer-content');
        $container.find('#fs-tree').html('<div style="text-align:center;padding:10px;"><i class="fa fa-spinner fa-spin"></i> 加载中...</div>');
        $.get('ajax.php', { act: 'list', parent_id: folderId }, function (res) {
            if (res.code == 0) {
                let pathStr = '/';
                if (res.path && res.path.length > 0) {
                    pathStr = '';
                    res.path.forEach(function (p) { pathStr += '/' + p.name; });
                }
                if (res.path && res.path.length > 0) {
                    const current = res.path[res.path.length - 1];
                    fsCurrentParentId = current.parent_id;
                } else {
                    fsCurrentParentId = 0;
                }
                window.fsCurrentParentId = fsCurrentParentId;
                $container.find('#fs-current-path').text(pathStr);
                $container.find('button[onclick*="loadSelectorFolder(fsCurrentParentId)"]').attr('onclick', 'loadSelectorFolder(' + fsCurrentParentId + ')');
                let html = '';
                html += '<div class="folder-tree-item" onclick="selectFsItem(' + folderId + ', this)">';
                html += '<i class="fa fa-folder-open"></i> . (当前文件夹)';
                html += '</div>';
                if (res.folders) {
                    res.folders.forEach(function (f) {
                        html += '<div class="folder-tree-item" onclick="selectFsItem(' + f.folder_id + ', this)" ondblclick="loadSelectorFolder(' + f.folder_id + ')">';
                        html += '<i class="fa fa-folder"></i> ' + f.name;
                        html += '<button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm pull-right" onclick="event.stopPropagation();loadSelectorFolder(' + f.folder_id + ')">进入</button>';
                        html += '</div>';
                    });
                }
                $container.find('#fs-tree').html(html);
            } else {
                $container.find('#fs-tree').html('<div class="text-danger">加载失败</div>');
            }
        }, 'json');
    }
    function selectFsItem(folderId, elem) {
        $('.folder-tree-item').removeClass('selected');
        $(elem).addClass('selected');
        fsSelectedFolderId = folderId;
        window.fsSelectedFolderId = folderId;
    }
    $(document).ready(function () {
        const clipboard = new Clipboard('.btn-copy');
        clipboard.on('success', function () { layer.msg('复制成功！', { icon: 1 }); });
        clipboard.on('error', function () { layer.msg('复制失败，请长按链接后手动复制', { icon: 2 }); });
    });
    window.set_file_price = set_file_price; window.delete_confirm = delete_confirm; window.rename_file = rename_file;
    window.set_password = set_password; window.open_share_settings_from_link = open_share_settings_from_link;
    window.set_file_share = set_file_share; window.toggle_hide = toggle_hide; window.move_file = move_file;
    window.copy_file = copy_file; window.openFolderSelector = openFolderSelector;
    window.loadSelectorFolder = loadSelectorFolder; window.selectFsItem = selectFsItem;
})(window, document, window.jQuery);
