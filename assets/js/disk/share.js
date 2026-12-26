(function (window, document, $) {
    'use strict';

    const KD = window.KD || {};
    const disk = KD.disk;
    const state = disk.state;
    const NOTICE_ALLOWED_TAGS = [
        'b', 'i', 'u', 's', 'strong', 'em', 'p', 'br', 'ul', 'ol', 'li',
        'code', 'pre', 'blockquote', 'h2', 'h3', 'h4', 'hr', 'span', 'div', 'a'
    ];
    const NOTICE_BLOCKED_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript',
        'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'link',
        'meta', 'base'
    ];

    function sanitizeNoticeHtml(value) {
        const source = String(value == null ? '' : value);
        if (source.trim() === '') {
            return '';
        }
        const parsed = new window.DOMParser().parseFromString(source, 'text/html');
        const container = document.createElement('div');
        function appendSafe(target, node) {
            if (node.nodeType === 3) {
                target.appendChild(document.createTextNode(node.nodeValue || ''));
                return;
            }
            if (node.nodeType !== 1) {
                return;
            }
            const tag = node.nodeName.toLowerCase();
            if (NOTICE_BLOCKED_TAGS.indexOf(tag) !== -1) {
                return;
            }
            if (NOTICE_ALLOWED_TAGS.indexOf(tag) === -1) {
                Array.prototype.forEach.call(node.childNodes, function (child) {
                    appendSafe(target, child);
                });
                return;
            }
            const element = document.createElement(tag);
            if (tag === 'a') {
                const href = String(node.getAttribute('href') || '').trim();
                if (/^(https?:\/\/|mailto:)/i.test(href)) {
                    element.setAttribute('href', href);
                    element.setAttribute('rel', 'noopener noreferrer');
                    element.setAttribute('target', '_blank');
                }
            }
            Array.prototype.forEach.call(node.childNodes, function (child) {
                appendSafe(element, child);
            });
            target.appendChild(element);
        }
        Array.prototype.forEach.call(parsed.body ? parsed.body.childNodes : [], function (child) {
            appendSafe(container, child);
        });
        return container.innerHTML;
    }

    function buildShareModalHtml(data, shareUrl) {
        const needPwd = !!data.share_need_pwd;
        const attrShareUrl = disk.escapeAttr(shareUrl);
        const attrSharePwd = disk.escapeAttr(data.share_pwd || '');
        const safeNotice = disk.escapeHtml(data.share_notice || '');
        const noticePreview = sanitizeNoticeHtml(data.share_notice || '');
        const previewHtml = noticePreview !== '' ? noticePreview : '<span class="text-muted">暂无公告内容</span>';

        return '<div class="share-settings-modal"><div class="share-settings-scroll">' +
            '<div class="share-section"><h4><i class="fa fa-link"></i> 分享链接</h4>' +
            '<div class="share-url-box">' +
            '<input type="text" id="share_url_input" class="form-control share-url-input" ' +
            'value="' + attrShareUrl + '" readonly>' +
            '<button type="button" class="btn btn-primary" data-share-action="copy-url">' +
            '<i class="fa fa-copy"></i> 复制</button>' +
            '</div></div>' +
            '<div class="share-section"><h4><i class="fa fa-lock"></i> 访问密码</h4>' +
            '<div class="form-group">' +
            '<div class="capsule-toggle ' + (needPwd ? 'active' : '') + '" id="capsule_toggle">' +
            '<div class="capsule-switch"></div>' +
            '<span class="capsule-label">' + (needPwd ? '已开启访问密码' : '未开启访问密码') + '</span>' +
            '</div>' +
            '<input type="hidden" id="share_need_pwd" value="' + (needPwd ? '1' : '0') + '">' +
            '</div>' +
            '<div class="pwd-input-area" id="pwd_input_group"' + (needPwd ? '' : ' hidden') + '>' +
            '<div class="pwd-input-header"><i class="fa fa-key"></i><span>访问密码设置</span></div>' +
            '<div class="pwd-input-wrapper">' +
            '<input type="password" id="share_pwd" class="form-control" ' +
            'placeholder="请输入访问密码" value="' + attrSharePwd + '">' +
            '<button type="button" class="pwd-toggle-visible" data-share-action="toggle-pwd" ' +
            'title="显示/隐藏密码"><i class="fa fa-eye" id="pwd_eye_icon"></i></button>' +
            '</div>' +
            '<div class="pwd-hint"><i class="fa fa-info-circle"></i>' +
            '<span>访问者需要输入此密码才能查看文件夹内容</span></div>' +
            '</div></div>' +
            '<div class="share-section"><h4><i class="fa fa-bullhorn"></i> 公告栏</h4>' +
            '<div class="form-group">' +
            '<textarea id="share_notice" class="form-control share-notice-textarea" rows="6" ' +
            'placeholder="在此输入公告内容，支持HTML标签">' + safeNotice + '</textarea>' +
            '<p class="help-block">支持HTML标签，如 &lt;b&gt;加粗&lt;/b&gt;、&lt;i&gt;斜体&lt;/i&gt;、' +
            '&lt;a href="..."&gt;链接&lt;/a&gt; 等</p>' +
            '</div></div>' +
            '<div class="share-section share-preview-section"><h4><i class="fa fa-eye"></i> 公告预览</h4>' +
            '<div id="notice_preview" class="notice-preview-box">' + previewHtml + '</div>' +
            '</div></div></div>';
    }

    function bindShareModalEvents(layero) {
        layero.on('click', '[data-share-action]', function () {
            const action = $(this).attr('data-share-action');
            if (action === 'copy-url') {
                copyShareUrl();
            } else if (action === 'toggle-pwd') {
                togglePwdVisible();
            }
        });

        layero.find('#capsule_toggle').on('click', function () {
            const $toggle = $(this);
            const $hidden = layero.find('#share_need_pwd');
            const isActive = $toggle.hasClass('active');
            if (isActive) {
                $toggle.removeClass('active');
                $toggle.find('.capsule-label').text('未开启访问密码');
                $hidden.val('0');
                layero.find('#pwd_input_group').prop('hidden', true);
            } else {
                $toggle.addClass('active');
                $toggle.find('.capsule-label').text('已开启访问密码');
                $hidden.val('1');
                layero.find('#pwd_input_group').prop('hidden', false);
            }
        });

        layero.find('#share_notice').on('input', function () {
            const content = $(this).val();
            const clean = sanitizeNoticeHtml(content);
            layero.find('#notice_preview').html(clean !== '' ? clean : '<span class="text-muted">暂无公告内容</span>');
        });
    }

    function openShareSettings(folderId) {
        layer.closeAll('page');
        const loadIndex = layer.load(1);
        KD.postJson('../ajax.php?act=get_share_info', { folder_id: folderId }).done(function (res) {
            layer.close(loadIndex);
            if (res.code !== 0) {
                KD.notifyError(res.msg);
                return;
            }
            const data = res.data;
            const shareUrl = new URL('../folder.php?key=' + encodeURIComponent(data.share_key), window.location.href).href;
            const isMobile = window.innerWidth <= 768;

            layer.open({
                type: 1,
                title: '分享设置 - ' + disk.escapeHtml(data.name),
                area: isMobile ? ['90%', '80%'] : ['600px', 'auto'],
                maxHeight: '80vh',
                content: buildShareModalHtml(data, shareUrl),
                btn: ['保存设置', '取消'],
                btnAlign: isMobile ? 'c' : 'r',
                yes: function (index) {
                    const needPwd = parseInt($('#share_need_pwd').val(), 10) || 0;
                    const pwd = $('#share_pwd').val().trim();
                    const notice = $('#share_notice').val();
                    if (needPwd && pwd === '') {
                        KD.notifyError('已开启访问密码，请填写密码');
                        return;
                    }
                    const saveIndex = layer.load(1);
                    KD.postJson('../ajax.php?act=set_share', {
                        folder_id: folderId,
                        share_need_pwd: needPwd,
                        share_pwd: pwd,
                        share_notice: notice
                    }).done(function (saveRes) {
                        layer.close(saveIndex);
                        if (saveRes.code === 0) {
                            KD.notifySuccess('保存成功', { time: 1400 }, function () {
                                layer.close(index);
                            });
                        } else {
                            KD.notifyError(saveRes.msg);
                        }
                    });
                },
                success: bindShareModalEvents
            });
        });
    }

    function copyShareUrl() {
        const input = document.getElementById('share_url_input');
        if (!input) return;
        input.select();
        input.setSelectionRange(0, 99999);
        if (document.execCommand('copy')) {
            KD.notifySuccess('链接已复制到剪贴板', { time: 1500 });
        } else {
            KD.notifyError('复制失败，请手动复制', { time: 1500 });
        }
    }

    function togglePwdVisible() {
        const $input = $('#share_pwd');
        const $icon = $('#pwd_eye_icon');
        if ($input.attr('type') === 'password') {
            $input.attr('type', 'text');
            $icon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            $input.attr('type', 'password');
            $icon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    }

    function previewTransfer(url) {
        const loadIndex = layer.load(1);
        KD.postJson('../ajax.php?act=transfer_preview', { url: url }).done(function (res) {
            layer.close(loadIndex);
            if (res.code !== 0) {
                KD.notifyError(res.msg);
                $('#transfer_preview').removeClass('show').html('');
                return;
            }
            const iconClass = res.type === 'folder' ? 'folder' : 'file';
            const icon = res.type === 'folder' ? 'fa-folder' : 'fa-file';
            let meta = res.type === 'file' ? disk.formatSize(res.size) : '文件夹';
            if (res.type !== 'file') {
                if (res.folder_count) meta += ' · ' + res.folder_count + ' 个子文件夹';
                if (res.file_count) meta += ' · ' + res.file_count + ' 个文件';
            }
            const html = '<div class="transfer-preview-header">' +
                '<i class="fa fa-info-circle"></i> 待转存内容</div>' +
                '<div class="transfer-item-info">' +
                '<div class="transfer-item-icon ' + iconClass + '"><i class="fa ' + icon + '"></i></div>' +
                '<div class="transfer-item-details">' +
                '<div class="transfer-item-name">' + disk.escapeHtml(res.name) + '</div>' +
                '<div class="transfer-item-meta">' + disk.escapeHtml(meta) + '</div>' +
                '</div></div>';
            $('#transfer_preview').html(html).addClass('show');
            if (res.need_password) {
                $('#transfer_password_section').addClass('show');
            } else {
                $('#transfer_password_section').removeClass('show');
            }
        }).fail(function () {
            layer.close(loadIndex);
            KD.notifyError('预览失败，请检查链接是否正确');
        });
    }

    function performTransfer(url, password, layerIndex) {
        const loadIndex = layer.load(1, { shade: [0.3, '#000'] });
        $('#transfer_progress').addClass('show');
        $('#transfer_progress_fill').css('width', '10%');
        $('#transfer_progress_text').text('正在转存...');

        KD.postJson('../ajax.php?act=transfer', {
            url: url,
            password: password,
            target_folder_id: state.currentFolderId,
            csrf_token: $('#csrf_token').val()
        }).done(function (res) {
            layer.close(loadIndex);
            $('#transfer_progress').removeClass('show');
            if (res.code === 0) {
                const successCount = res.success_count || 1;
                const failCount = res.fail_count || 0;
                let msg = successCount > 0 ? '成功转存 ' + successCount + ' 个项目' : '';
                if (failCount > 0) {
                    msg += msg ? '，失败 ' + failCount + ' 个' : '失败 ' + failCount + ' 个';
                }
                KD.notifySuccess(msg, { time: 1400 }, function () {
                    layer.close(layerIndex);
                    disk.loadFolder(state.currentFolderId);
                });
            } else {
                KD.notifyError(res.msg);
            }
        }).fail(function () {
            layer.close(loadIndex);
            $('#transfer_progress').removeClass('show');
            KD.notifyError('转存失败，请检查链接或密码是否正确');
        });
    }

    function buildTransferModalHtml() {
        const urlHint = '例如: https://example.com/file.php?hash=xxx 或 ' +
            'https://example.com/folder.php?key=xxx';
        return '<div class="transfer-modal-content">' +
            '<div class="transfer-input-group">' +
            '<label><i class="fa fa-link"></i> 请粘贴文件/文件夹直链或普通链接</label>' +
            '<input type="text" id="transfer_url" class="form-control transfer-url-input" ' +
            'placeholder="' + urlHint + '">' +
            '</div>' +
            '<div id="transfer_preview" class="transfer-preview"></div>' +
            '<div id="transfer_password_section" class="transfer-password-section">' +
            '<div class="transfer-password-header"><i class="fa fa-lock"></i> 该文件/文件夹已设置访问密码</div>' +
            '<input type="password" id="transfer_password" class="form-control" placeholder="请输入访问密码">' +
            '</div>' +
            '<div id="transfer_progress" class="transfer-progress">' +
            '<div class="transfer-progress-bar">' +
            '<div id="transfer_progress_fill" class="transfer-progress-fill"></div>' +
            '</div>' +
            '<div id="transfer_progress_text" class="transfer-progress-text">准备中...</div>' +
            '</div></div>';
    }

    function openTransferModal() {
        const isMobile = window.innerWidth <= 768;
        layer.open({
            type: 1,
            title: '转存文件/文件夹',
            area: isMobile ? ['90%', 'auto'] : ['500px', 'auto'],
            content: buildTransferModalHtml(),
            btn: ['转存到网盘', '取消'],
            btnAlign: 'c',
            yes: function (index) {
                const url = $('#transfer_url').val().trim();
                const password = $('#transfer_password').val().trim();
                if (!url) {
                    KD.notifyError('请输入链接');
                    return;
                }
                performTransfer(url, password, index);
            },
            success: function () {
                $('#transfer_url').on('input', function () {
                    const url = $(this).val().trim();
                    if (url.length > 10) {
                        previewTransfer(url);
                    } else {
                        $('#transfer_preview').removeClass('show').html('');
                        $('#transfer_password_section').removeClass('show');
                    }
                });
            }
        });
    }

    disk.openShareSettings = openShareSettings;
    disk.openTransferModal = openTransferModal;
    disk.copyShareUrl = copyShareUrl;
    disk.togglePwdVisible = togglePwdVisible;
    disk.previewTransfer = previewTransfer;
    disk.performTransfer = performTransfer;
})(window, document, window.jQuery);
