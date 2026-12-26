(function (window, document) {
    'use strict';
    const STORAGE_KEY = 'file_page_active_tab';
    const STORAGE_EXPIRE = 30 * 60 * 1000;
    function getPageHash() {
        const urlParams = new URLSearchParams(window.location.search);
        return urlParams.get('hash') || '';
    }
    function saveActiveTab(tabName) {
        const data = {
            tab: tabName,
            hash: getPageHash(),
            timestamp: Date.now()
        };
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
        } catch (e) {}
    }
    function getSavedTab() {
        try {
            const data = localStorage.getItem(STORAGE_KEY);
            if (!data) return null;
            const parsed = JSON.parse(data);
            const now = Date.now();
            if (now - parsed.timestamp > STORAGE_EXPIRE) {
                localStorage.removeItem(STORAGE_KEY);
                return null;
            }
            if (parsed.hash !== getPageHash()) {
                return null;
            }
            return parsed.tab;
        } catch (e) {
            return null;
        }
    }
    function switchToTab(tabName) {
        document.querySelectorAll('.file-tab').forEach(function (tab) {
            tab.classList.remove('active');
            if (tab.getAttribute('data-tab') === tabName) {
                tab.classList.add('active');
            }
        });
        document.querySelectorAll('.tab-content-pane').forEach(function (pane) {
            pane.classList.remove('active');
        });
        const targetPane = document.getElementById('tab-' + tabName);
        if (targetPane) {
            targetPane.classList.add('active');
        }
    }
    function initTabs() {
        const tabs = document.querySelectorAll('.file-tab');
        if (!tabs.length) return;
        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                const targetTab = this.getAttribute('data-tab');
                switchToTab(targetTab);
                saveActiveTab(targetTab);
            });
        });
        const savedTab = getSavedTab();
        if (savedTab) {
            let tabExists = false;
            tabs.forEach(function (tab) {
                if (tab.getAttribute('data-tab') === savedTab) {
                    tabExists = true;
                }
            });
            if (tabExists) {
                switchToTab(savedTab);
            }
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTabs);
    } else {
        initTabs();
    }
})(window, document);

(function (window, document, $) {
    'use strict';

    const KD = window.KD = window.KD || {};
    let detailConfig = null;

    function readDetailConfig() {
        if (detailConfig !== null) {
            return detailConfig;
        }
        const node = document.getElementById('file-detail-config');
        if (!node) {
            detailConfig = {};
            return detailConfig;
        }
        try {
            detailConfig = JSON.parse(node.textContent || '{}') || {};
        } catch (error) {
            detailConfig = {};
        }
        return detailConfig;
    }

    function requireLogin() {
        const config = readDetailConfig();
        if (config.isLoggedIn === false) {
            window.location.href = config.loginUrl || '../user/login.php';
            return true;
        }
        return false;
    }

    function failLoading(loadIndex, message) {
        layer.close(loadIndex);
        KD.notifyError(message);
    }

    function postFileAction(action, data, handlers) {
        const loadIndex = layer.load(2);
        KD.postJson('ajax.php?act=' + action, data)
            .done(function (res) {
                layer.close(loadIndex);
                handlers.success(res);
            })
            .fail(function () {
                failLoading(loadIndex, handlers.failMessage || '请求失败，请检查网络');
            });
    }

    function buildPriceModalHtml() {
        return '<div class="file-modal-body">' +
            '<label for="file-price-input" class="file-modal-label">付费金额（元）</label>' +
            '<input type="number" id="file-price-input" class="form-control" ' +
            'min="0" max="999999.99" step="0.01" placeholder="例如 9.90">' +
            '<p class="file-modal-help">' +
            '填 0 表示取消付费查看；开启后查看和下载需先付费，文件会自动隐藏且不在文件广场展示。' +
            '</p>' +
            '</div>';
    }

    function openPriceModal(currentPrice) {
        layer.open({
            type: 1,
            title: '付费查看设置',
            area: ['min(92vw, 440px)', 'auto'],
            content: buildPriceModalHtml(),
            btn: ['保存', '取消'],
            success: function (layero) {
                layero.find('#file-price-input').val(currentPrice);
            },
            yes: function (layerIndex) {
                const raw = String($('#file-price-input').val() || '').trim();
                const price = Number(raw);
                if (raw === '' || !Number.isFinite(price) || price < 0 || price > 999999.99) {
                    KD.notifyError('请输入 0 到 999999.99 之间的金额');
                    return;
                }
                postFileAction('set_file_price', {
                    hash: $('#hash').val(),
                    price: price.toFixed(2),
                    csrf_token: $('#csrf_token').val()
                }, {
                    success: function (res) {
                        if (Number(res.code) === 0) {
                            layer.close(layerIndex);
                            KD.notifySuccess(res.msg, { time: 1400 }, function () {
                                window.location.reload();
                            });
                            return;
                        }
                        KD.notifyError(res.msg);
                    },
                    failMessage: '保存失败，请检查网络后重试'
                });
            }
        });
    }

    function setFilePrice() {
        if (requireLogin()) {
            return;
        }
        const config = readDetailConfig();
        const currentPrice = config.payPrice !== undefined && config.payPrice !== null ? String(config.payPrice) : '';
        openPriceModal(currentPrice);
    }

    function requestDelete(hash, csrfToken, confirmIndex) {
        postFileAction('delete_file', {
            hash: hash,
            csrf_token: csrfToken
        }, {
            success: function (data) {
                layer.close(confirmIndex);
                if (Number(data.code) === 0) {
                    KD.notifySuccess('删除成功', { time: 1400 }, function () {
                        const config = readDetailConfig();
                        window.location.href = config.managerReturnUrl || './?m=mine';
                    });
                    return;
                }
                KD.notifyError(data.msg);
            },
            failMessage: '服务器错误'
        });
    }

    function deleteConfirm() {
        const hash = $('#hash').val();
        const csrfToken = $('#csrf_token').val();
        const confirmIndex = layer.confirm(
            '删除文件后不可恢复，确定删除吗？',
            { btn: ['确定', '取消'], icon: 0 },
            function () {
                requestDelete(hash, csrfToken, confirmIndex);
            },
            function () {
                layer.close(confirmIndex);
            }
        );
    }

    function requestRename(id, value, index) {
        postFileAction('rename_file', {
            file_id: id,
            new_name: value
        }, {
            success: function (res) {
                if (Number(res.code) === 0) {
                    KD.notifySuccess('重命名成功', { time: 1200 }, function () {
                        window.location.reload();
                    });
                } else {
                    KD.notifyError(res.msg);
                }
                layer.close(index);
            },
            failMessage: '请求失败，请检查网络'
        });
    }

    function renameFile(id, name) {
        layer.prompt({ title: '重命名文件', value: name }, function (value, index) {
            requestRename(id, value, index);
        });
    }

    function buildPasswordModalHtml(hasPassword) {
        const oldField = hasPassword
            ? '<input type="password" id="old_pwd" class="form-control" placeholder="原密码（当前已设密，修改或清除请先输入原密码）">'
            : '<input type="password" id="old_pwd" class="form-control" placeholder="原密码（当前未设密，无需填写）" disabled>';
        return '<div class="file-modal-body">' +
            oldField +
            '<br>' +
            '<input type="password" id="new_pwd" class="form-control" placeholder="新密码(留空则清除)">' +
            '</div>';
    }

    function savePassword(id, index, oldPasswordValue, newPasswordValue) {
        postFileAction('set_password', {
            file_id: id,
            password: newPasswordValue,
            old_password: oldPasswordValue
        }, {
            success: function (saveRes) {
                if (Number(saveRes.code) === 0) {
                    layer.close(index);
                    KD.notifySuccess('密码设置成功', { time: 1200 });
                    return;
                }
                KD.notifyError(saveRes.msg);
            },
            failMessage: '请求失败，请检查网络'
        });
    }

    function openPasswordModal(id, hasPassword) {
        layer.open({
            type: 1,
            title: '设置/修改密码',
            content: buildPasswordModalHtml(hasPassword),
            btn: ['确定', '取消'],
            yes: function (index) {
                const oldPasswordValue = hasPassword ? String($('#old_pwd').val() || '') : '';
                const newPasswordValue = String($('#new_pwd').val() || '');
                savePassword(id, index, oldPasswordValue, newPasswordValue);
            }
        });
    }

    function setPassword(id) {
        postFileAction('get_password', { file_id: id }, {
            success: function (res) {
                const hasPassword = Number(res.code) === 0 && res.has_password === true;
                openPasswordModal(id, hasPassword);
            },
            failMessage: '请求失败，请检查网络'
        });
    }

    function openShareSettings(id) {
        const managerTab = document.querySelector('.file-tab[data-tab="manager"]');
        if (managerTab) {
            managerTab.click();
        }
        setFileShare(id);
    }

    function buildShareSettingsHtml(data) {
        const hasExpiry = Boolean(data.share_expires_at);
        const expiryText = hasExpiry ? String(data.share_expires_at) : '永久有效';
        const directChecked = parseInt(data.direct_share_enabled, 10) ? ' checked' : '';
        const normalChecked = parseInt(data.normal_share_enabled, 10) ? ' checked' : '';
        const keepOption = hasExpiry
            ? '<option value="keep">保持至 ' + KD.escapeHtml(expiryText) + '</option>'
            : '';
        const shareLink = KD.escapeHtml(data.share_link || '开启普通链接并保存后生成');
        const directLink = KD.escapeHtml(data.direct_link || '开启直链并保存后生成');
        const shareNotice = KD.escapeHtml(data.share_notice || '');

        return '<div class="share-setting-box">' +
            '<p class="share-setting-tip">' +
            '关闭两项后，直链、普通分享链接、文件广场和转存都会立即失效；文件仍只在您的网盘中保留。' +
            '</p>' +
            '<div class="share-switch-row">' +
            '<div>' +
            '<div class="share-switch-title">打开直链</div>' +
            '<div class="share-switch-sub">用于 file.php、查看、下载和播放器链接</div>' +
            '</div>' +
            '<label class="share-pill">' +
            '<input id="direct_share_enabled" type="checkbox"' + directChecked + '>' +
            '<span></span>' +
            '</label>' +
            '</div>' +
            '<div class="share-switch-row">' +
            '<div>' +
            '<div class="share-switch-title">打开普通链接</div>' +
            '<div class="share-switch-sub">用于带分享页、公告和密码验证的链接</div>' +
            '</div>' +
            '<label class="share-pill">' +
            '<input id="normal_share_enabled" type="checkbox"' + normalChecked + '>' +
            '<span></span>' +
            '</label>' +
            '</div>' +
            '<section class="share-option-section">' +
            '<h3 class="share-option-heading"><i class="fa fa-clock-o"></i>分享链接时效</h3>' +
            '<select id="share_expiry" class="share-expiry-select">' +
            keepOption +
            '<option value="permanent">永久有效</option>' +
            '<option value="7d">7 天后失效</option>' +
            '<option value="30d">30 天后失效</option>' +
            '</select>' +
            '<p class="share-option-help">设置链接自动失效时间，到期后访客将无法访问。</p>' +
            '</section>' +
            '<div class="share-links-preview">' +
            '<div>普通链接：' + shareLink + '</div>' +
            '<div class="share-links-preview-direct">直链：' + directLink + '</div>' +
            '</div>' +
            '<section class="share-option-section">' +
            '<h3 class="share-option-heading"><i class="fa fa-bullhorn"></i>分享公告</h3>' +
            '<textarea id="share_notice" class="share-notice-input" rows="4" ' +
            'placeholder="输入公告内容；支持 HTML，留空则不显示">' + shareNotice + '</textarea>' +
            '<p class="share-option-help">公告会显示在分享页面，可添加文字或 HTML 内容。</p>' +
            '</section>' +
            '</div>';
    }

    function saveShareSettings(id, index, directEnabled, normalEnabled) {
        postFileAction('set_file_share', {
            file_id: id,
            share_notice: $('#share_notice').val(),
            direct_share_enabled: directEnabled,
            normal_share_enabled: normalEnabled,
            expiry: $('#share_expiry').val()
        }, {
            success: function (saveRes) {
                if (Number(saveRes.code) === 0) {
                    layer.close(index);
                    KD.notifySuccess('分享设置已保存', { time: 1200 }, function () {
                        window.location.reload();
                    });
                    return;
                }
                KD.notifyError(saveRes.msg);
            },
            failMessage: '请求失败，请检查网络'
        });
    }

    function handleShareSettingsSubmit(id, index) {
        const directEnabled = $('#direct_share_enabled').prop('checked') ? 1 : 0;
        const normalEnabled = $('#normal_share_enabled').prop('checked') ? 1 : 0;
        const disableTip = '关闭后所有公开链接、文件广场展示和转存都会立即失效，仍要继续吗？';
        if (!directEnabled && !normalEnabled && !window.confirm(disableTip)) {
            return;
        }
        saveShareSettings(id, index, directEnabled, normalEnabled);
    }

    function openShareSettingsModal(id, data) {
        const isMobile = window.innerWidth <= 768;
        layer.open({
            type: 1,
            title: '分享链接设置',
            area: isMobile ? ['92%', 'auto'] : ['540px', 'auto'],
            maxHeight: isMobile ? '85vh' : '80vh',
            content: buildShareSettingsHtml(data),
            btn: ['保存设置', '取消'],
            btnAlign: isMobile ? 'c' : 'r',
            success: function (layero) {
                if (typeof KD.cbInitSelects === 'function') {
                    KD.cbInitSelects(layero[0]);
                }
            },
            yes: function (index) {
                handleShareSettingsSubmit(id, index);
            }
        });
    }

    function setFileShare(id) {
        postFileAction('get_file_share_info', { file_id: id }, {
            success: function (res) {
                if (Number(res.code) !== 0) {
                    KD.notifyError(res.msg);
                    return;
                }
                openShareSettingsModal(id, res.data || {});
            },
            failMessage: '请求失败，请检查网络'
        });
    }

    function toggleHide(id) {
        postFileAction('toggle_hide', {
            id: id,
            csrf_token: $('#csrf_token').val()
        }, {
            success: function (res) {
                if (Number(res.code) === 0) {
                    const message = Number(res.hide) === 1 ? '文件已隐藏' : '文件已显示';
                    KD.notifySuccess(message, { time: 1200 }, function () {
                        window.location.reload();
                    });
                    return;
                }
                KD.notifyError(res.msg);
            },
            failMessage: '请求失败，请检查网络'
        });
    }

    function moveFile(id) {
        if (requireLogin()) {
            return;
        }
        openFolderSelector(function (targetId) {
            postFileAction('move', {
                target_folder_id: targetId,
                file_ids: [id]
            }, {
                success: function (res) {
                    if (Number(res.code) === 0) {
                        KD.notifySuccess('移动成功', { time: 1200 }, function () {
                            window.location.reload();
                        });
                        return;
                    }
                    KD.notifyError(res.msg);
                },
                failMessage: '请求失败，请检查网络'
            });
        });
    }

    function copyFile(id) {
        if (requireLogin()) {
            return;
        }
        openFolderSelector(function (targetId) {
            postFileAction('batch_copy', {
                file_ids: [id],
                target_folder_id: targetId
            }, {
                success: function (res) {
                    if (Number(res.code) === 0) {
                        KD.notifySuccess('复制成功', { time: 1200 });
                        return;
                    }
                    KD.notifyError(res.msg);
                },
                failMessage: '请求失败，请检查网络'
            });
        });
    }

    function openFolderSelector(callback) {
        KD.folderSelector.open({ endpoint: 'ajax.php' }, callback);
    }

    function initClipboard() {
        if (typeof window.Clipboard !== 'function') {
            return;
        }
        const clipboard = new window.Clipboard('.btn-copy');
        clipboard.on('success', function () {
            KD.notifySuccess('复制成功！');
        });
        clipboard.on('error', function () {
            KD.notifyError('复制失败，请长按链接后手动复制');
        });
    }

    $(document).ready(initClipboard);

    KD.file = {
        setFilePrice: setFilePrice,
        deleteConfirm: deleteConfirm,
        renameFile: renameFile,
        setPassword: setPassword,
        openShareSettings: openShareSettings,
        setFileShare: setFileShare,
        toggleHide: toggleHide,
        moveFile: moveFile,
        copyFile: copyFile
    };
})(window, document, window.jQuery);

(function (window, document) {
    'use strict';

    if (typeof window.Clipboard === 'undefined' && typeof window.ClipboardJS !== 'undefined') {
        window.Clipboard = window.ClipboardJS;
    }

    function readConfig() {
        const node = document.getElementById('file-detail-config');
        if (!node) {
            return {};
        }
        try {
            return JSON.parse(node.textContent || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    function initQr(config) {
        const container = document.getElementById('qrcode');
        const QR = window.QRCode;
        if (!container || typeof QR === 'undefined' || typeof config.qrText !== 'string' || config.qrText === '') {
            return;
        }
        new QR(container, {
            text: config.qrText,
            width: 180,
            height: 180,
            correctLevel: QR.CorrectLevel.M
        });
    }

    function fileApi() {
        const KD = window.KD || {};
        return KD.file || null;
    }

    function bindActions() {
        const api = fileApi();
        if (!api) {
            return;
        }
        document.querySelectorAll('[data-file-rename]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.renameFile(button.getAttribute('data-file-rename'), button.getAttribute('data-file-name') || '');
            });
        });
        document.querySelectorAll('[data-file-move]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.moveFile(button.getAttribute('data-file-move'));
            });
        });
        document.querySelectorAll('[data-file-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.copyFile(button.getAttribute('data-file-copy'));
            });
        });
        document.querySelectorAll('[data-file-toggle-hide]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.toggleHide(button.getAttribute('data-file-toggle-hide'));
            });
        });
        document.querySelectorAll('[data-file-password]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.setPassword(button.getAttribute('data-file-password'));
            });
        });
        document.querySelectorAll('[data-file-share]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.setFileShare(button.getAttribute('data-file-share'));
            });
        });
        document.querySelectorAll('[data-file-price]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.setFilePrice();
            });
        });
        document.querySelectorAll('[data-file-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                api.deleteConfirm();
            });
        });
        document.querySelectorAll('[data-file-share-settings]').forEach(function (element) {
            const open = function (event) {
                if (event.type === 'keydown') {
                    const key = event.key || '';
                    if (key !== 'Enter' && key !== ' ') {
                        return;
                    }
                    event.preventDefault();
                }
                api.openShareSettings(element.getAttribute('data-file-share-settings'));
            };
            element.addEventListener('click', open);
            element.addEventListener('keydown', open);
        });
    }

    function setTextPreviewState(container, message, isError) {
        const state = container.querySelector('[data-text-preview-state]');
        if (!state) {
            return;
        }
        state.hidden = false;
        state.classList.toggle('is-error', Boolean(isError));
        const icon = state.querySelector('i');
        const label = state.querySelector('span');
        if (icon) {
            icon.className = isError ? 'fa fa-exclamation-triangle' : 'fa fa-refresh fa-spin';
        }
        if (label) {
            label.textContent = message;
        }
    }

    function initTextPreview() {
        const container = document.getElementById('file-text-preview');
        if (!container) {
            return;
        }
        const url = container.getAttribute('data-text-preview-url') || '';
        const content = container.querySelector('[data-text-preview-content]');
        const state = container.querySelector('[data-text-preview-state]');
        if (!url || !content || !state) {
            return;
        }
        const maxBytes = parseInt(container.getAttribute('data-text-preview-max-bytes') || '0', 10) || 0;
        fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'text/plain' }
        }).then(function (response) {
            if (!response.ok) {
                if (response.status === 413) {
                    throw new Error('文件较大，暂不支持在线预览，请下载后查看');
                }
                throw new Error('文本内容加载失败（' + response.status + '），请下载后查看');
            }
            const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
            if (contentType !== '' && contentType.indexOf('text/plain') !== 0) {
                throw new Error('该文件暂不支持在线预览，请下载后查看');
            }
            const contentLength = parseInt(response.headers.get('Content-Length') || '0', 10) || 0;
            if (maxBytes > 0 && contentLength > maxBytes) {
                throw new Error('文件较大，暂不支持在线预览，请下载后查看');
            }
            return response.text();
        }).then(function (text) {
            content.textContent = text;
            content.hidden = false;
            state.hidden = true;
            state.remove();
        }).catch(function (error) {
            const message = error && error.message ? error.message : '文本内容加载失败，请下载后查看';
            setTextPreviewState(container, message, true);
        });
    }

    function init() {
        const config = readConfig();
        initQr(config);
        bindActions();
        initTextPreview();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
