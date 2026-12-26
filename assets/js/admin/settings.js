(function (window, document, $) {
    'use strict';

    const KD = window.KD = window.KD || {};

    function syncVerifyProviderConfig() {
        const provider = $("select[name='verify_provider']").val();
        $('[data-verify-provider]').each(function () {
            $(this).toggle($(this).attr('data-verify-provider') === provider);
        });
    }

    function saveSetting(form) {
        if (!form) {
            return false;
        }
        const loadIndex = layer.load(2, { shade: [0.1, '#fff'] });
        $.ajax({
            type: 'POST',
            url: 'ajax.php?act=set',
            data: $(form).serialize() + '&csrf_token=' + encodeURIComponent($('[name="csrf_token"]').val() || ''),
            dataType: 'json',
            success: function (data) {
                layer.close(loadIndex);
                if (Number(data.code) === 0) {
                    layer.msg('设置保存成功！', {
                        icon: 1,
                        time: 1400
                    }, function () {
                        window.location.reload();
                    });
                } else {
                    layer.msg(data.msg, { icon: 2 });
                }
            },
            error: function () {
                layer.close(loadIndex);
                layer.msg('服务器错误', { icon: 2 });
            }
        });
        return false;
    }

    function checkResetStatus() {
        const loadIndex = layer.load(2, { shade: [0.1, '#fff'] });
        $.ajax({
            type: 'POST',
            url: 'ajax.php?act=check_traffic_reset_status',
            data: {
                csrf_token: $('[name="csrf_token"]').val()
            },
            dataType: 'json',
            success: function (data) {
                layer.close(loadIndex);
                if (Number(data.code) !== 0) {
                    layer.msg('检查失败：' + (data.msg || ''), { icon: 2 });
                    return;
                }
                const config = data.config || {};
                const stats = data.stats || {};
                let html = '<h5>流量重置状态检查结果</h5>';
                html += '<table class="data-table">';
                html += '<thead><tr><th>检查项</th><th>状态</th><th>说明</th></tr></thead><tbody>';
                html += '<tr><td>配置值</td><td>' + KD.escapeHtml(config.interval) + '天</td><td>当前设置的重置周期</td></tr>';
                html += '<tr><td>用户总数</td><td>' + KD.escapeHtml(stats.total_users) + '</td><td>系统中的用户数量</td></tr>';
                html += '<tr><td>有重置时间的用户</td><td>' + KD.escapeHtml(stats.users_with_reset) + '</td><td>已设置重置基准的用户</td></tr>';
                html += '<tr><td>最近重置</td><td>' + KD.escapeHtml(stats.last_reset) + '</td><td>最近一次重置时间</td></tr>';
                html += '</tbody></table>';
                const issues = Array.isArray(data.issues) ? data.issues : [];
                if (issues.length > 0) {
                    html += '<h5 class="text-warning reset-issues-heading">发现的问题：</h5><ul class="text-warning reset-issues-list">';
                    issues.forEach(function (issue) {
                        html += '<li>' + KD.escapeHtml(issue) + '</li>';
                    });
                    html += '</ul>';
                } else {
                    html += '<h5 class="text-success reset-clear-heading"><i class="fa fa-check-circle"></i> 未发现问题</h5>';
                }
                const infoEl = document.getElementById('reset-status-info');
                if (infoEl) {
                    infoEl.innerHTML = html;
                    infoEl.style.display = 'block';
                }
            },
            error: function () {
                layer.close(loadIndex);
                layer.msg('检查失败，请稍后重试', { icon: 2 });
            }
        });
    }

    function fixResetIssues() {
        layer.confirm('确定要修复流量重置问题吗？<br>这将为所有没有重置时间的用户设置基准时间。', {
            btn: ['确定修复', '取消']
        }, function () {
            const loadIndex = layer.load(2, { shade: [0.1, '#fff'] });
            $.ajax({
                type: 'POST',
                url: 'ajax.php?act=fix_traffic_reset',
                data: {
                    csrf_token: $('[name="csrf_token"]').val()
                },
                dataType: 'json',
                success: function (data) {
                    layer.close(loadIndex);
                    if (Number(data.code) === 0) {
                        layer.msg('修复完成！修复了 ' + KD.escapeHtml(data.fixed_count) + ' 个用户。', {
                            icon: 1,
                            time: 1400
                        }, function () {
                            checkResetStatus();
                        });
                        return;
                    }
                    layer.msg('修复失败：' + (data.msg || ''), { icon: 2 });
                },
                error: function () {
                    layer.close(loadIndex);
                    layer.msg('修复失败，请稍后重试', { icon: 2 });
                }
            });
        });
    }

    function bindEvents() {
        if (!document.querySelector('.settings-content')) {
            return;
        }
        $('select[default]').each(function () {
            $(this).val($(this).attr('default') || 0);
        });
        $('form[data-settings-form]').on('submit', function (event) {
            event.preventDefault();
            saveSetting(this);
        });
        $("select[name='verify_provider']").on('change', syncVerifyProviderConfig);
        syncVerifyProviderConfig();
        $("select[name='quicklogin']").on('change', function () {
            if (String($(this).val()) === '1') {
                $('#quicklogin_config').show();
            } else {
                $('#quicklogin_config').hide();
            }
        });
        $("select[name='green_check']").on('change', function () {
            const value = String($(this).val());
            if (value === '1') {
                $('#green_aliyun').show();
                $('#green_qcloud').hide();
            } else if (value === '2') {
                $('#green_aliyun').hide();
                $('#green_qcloud').show();
            } else {
                $('#green_aliyun').hide();
                $('#green_qcloud').hide();
            }
        });
        $("select[name='green_check_porn']").on('change', function () {
            if (String($(this).val()) === '1') {
                $('#green_check_porn_').show();
            } else {
                $('#green_check_porn_').hide();
            }
        });
        $("select[name='green_check_terrorism']").on('change', function () {
            if (String($(this).val()) === '1') {
                $('#green_check_terrorism_').show();
            } else {
                $('#green_check_terrorism_').hide();
            }
        });
        $('[data-settings-action="check-reset-status"]').on('click', checkResetStatus);
        $('[data-settings-action="fix-reset-issues"]').on('click', fixResetIssues);
    }

    bindEvents();

    KD.admin = KD.admin || {};
    KD.admin.set = {
        syncVerifyProviderConfig: syncVerifyProviderConfig,
        saveSetting: saveSetting,
        checkResetStatus: checkResetStatus,
        fixResetIssues: fixResetIssues
    };
})(window, document, window.jQuery);

(function (window, document, $) {
    'use strict';
    if (!document.getElementById('ip-detection-status')) {
        return;
    }
    function loadIpSourceData() {
        const status = $('#ip-detection-status');
        status.removeClass('is-error is-success').html('<i class="fa fa-circle-o-notch fa-spin"></i> 正在检测请求地址…');
        $('#ip-refresh-button').prop('disabled', true);
        $.ajax({ type: 'GET', url: 'ajax.php?act=ip_type', dataType: 'json' }).done(function (data) {
            if (!Array.isArray(data) || data.length !== 3) {
                status.addClass('is-error').text('检测结果格式异常，请稍后重试。');
                return;
            }
            $.each(data, function (k, item) {
                $('[data-ip-source="' + k + '"]').text(item.ip || '未获取到地址');
                $('[data-city-source="' + k + '"]').text(item.city || '');
            });
            status.addClass('is-success').html('<i class="fa fa-check-circle"></i> 检测完成');
        }).fail(function () {
            status.addClass('is-error').text('检测失败，请检查网络后重试。');
            $('[data-ip-source]').text('检测失败');
        }).always(function () {
            $('#ip-refresh-button').prop('disabled', false);
        });
    }
    $(document).ready(function () {
        $('input[name="ip_type"]').on('change', function () {
            $('.ip-source-option').removeClass('is-selected');
            $(this).closest('.ip-source-option').addClass('is-selected');
        });
        $('#ip-refresh-button').on('click', loadIpSourceData);
        loadIpSourceData();
    });
})(window, document, window.jQuery);

(function (window, document, $) {
    'use strict';
    if (!document.querySelector('[data-announcement-toggle], [data-announcement-delete]')) {
        return;
    }

    function deleteAnnouncement(id) {
        if (!window.confirm('确定要删除这条公告吗？')) {
            return;
        }
        $.ajax({
            type: 'POST',
            url: './set.php?mode=announcement',
            data: { do: 'delete', id: id },
            dataType: 'json',
            success: function (data) {
                if (Number(data.code) === 0) {
                    window.alert('删除成功');
                    window.location.reload();
                    return;
                }
                window.alert(data.msg);
            }
        });
    }

    function toggleAnnouncement(id, status) {
        const message = Number(status) === 1 ? '启用' : '禁用';
        if (!window.confirm('确定要' + message + '这条公告吗？')) {
            return;
        }
        $.ajax({
            type: 'POST',
            url: './set.php?mode=announcement',
            data: { do: 'toggle', id: id, status: status },
            dataType: 'json',
            success: function (data) {
                if (Number(data.code) === 0) {
                    window.alert('操作成功');
                    window.location.reload();
                    return;
                }
                window.alert(data.msg);
            }
        });
    }

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        const toggleBtn = target.closest('[data-announcement-toggle]');
        if (toggleBtn) {
            toggleAnnouncement(
                Number(toggleBtn.getAttribute('data-announcement-toggle')) || 0,
                Number(toggleBtn.getAttribute('data-announcement-status')) || 0
            );
            return;
        }
        const deleteBtn = target.closest('[data-announcement-delete]');
        if (deleteBtn) {
            deleteAnnouncement(Number(deleteBtn.getAttribute('data-announcement-delete')) || 0);
        }
    });
})(window, document, window.jQuery);

(function (window, document, $) {
    'use strict';
    if (!document.getElementById('emailConfigForm')) {
        return;
    }
    function bindEmailForm(formSelector, loadingText, buildData) {
        $(formSelector).on('submit', function (e) {
            e.preventDefault();
            const submitBtn = $(this).find('button[type="submit"]');
            const originalText = submitBtn.html();
            submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> ' + loadingText);
            $.ajax({
                type: 'POST',
                url: './set.php?mode=email',
                data: buildData.call(this),
                dataType: 'json',
                success: function (response) {
                    if (response.code === 0) {
                        layer.msg(response.msg, { icon: 1 });
                    } else {
                        layer.msg(response.msg, { icon: 2 });
                    }
                    submitBtn.prop('disabled', false).html(originalText);
                },
                error: function () {
                    layer.msg('网络错误，请稍后重试', { icon: 2 });
                    submitBtn.prop('disabled', false).html(originalText);
                }
            });
        });
    }
    $(document).ready(function () {
        bindEmailForm('#emailConfigForm', '保存中...', function () {
            return $(this).serialize() + '&action=save_config';
        });
        $('#testForm').on('submit', function (e) {
            e.preventDefault();
            const testEmail = $(this).find('input[name="test_email"]').val();
            if (!testEmail) {
                layer.msg('请输入测试邮箱地址', { icon: 2 });
                return;
            }
            const submitBtn = $(this).find('button[type="submit"]');
            const originalText = submitBtn.html();
            submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 发送中...');
            $.ajax({
                type: 'POST',
                url: './set.php?mode=email',
                data: { action: 'test_email', test_email: testEmail, csrf_token: $('#emailConfigForm input[name="csrf_token"]').val() },
                dataType: 'json',
                success: function (response) {
                    if (response.code === 0) {
                        layer.msg(response.msg, { icon: 1 });
                    } else {
                        layer.msg('发送失败: ' + response.msg, { icon: 2 });
                    }
                    submitBtn.prop('disabled', false).html(originalText);
                },
                error: function () {
                    layer.msg('网络错误，请稍后重试', { icon: 2 });
                    submitBtn.prop('disabled', false).html(originalText);
                }
            });
        });
    });
    function cleanupCodes() {
        const days = $('#cleanupDays').val();
        layer.confirm('确定要清理 ' + days + ' 天前的过期验证码记录吗？', { icon: 3, title: '提示' }, function (index) {
            $.ajax({
                type: 'POST',
                url: './set.php?mode=email',
                data: { action: 'cleanup_codes', days: days, csrf_token: $('#emailConfigForm input[name="csrf_token"]').val() },
                dataType: 'json',
                success: function (response) {
                    if (Number(response.code) === 0) {
                        layer.msg(response.msg, { icon: 1 }, function () {
                            window.location.reload();
                        });
                    } else {
                        layer.msg('清理失败: ' + response.msg, { icon: 2 });
                    }
                },
                error: function () {
                    layer.msg('网络错误，请稍后重试', { icon: 2 });
                }
            });
            layer.close(index);
        });
    }
    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        if (target.closest('[data-cleanup-codes]')) {
            cleanupCodes();
        }
    });
})(window, document, window.jQuery);

(function (window, document, $) {
    'use strict';
    if (!document.getElementById('storage_select')) {
        return;
    }

    const KD = window.KD = window.KD || {};

    function updateStorageCards() {
        const storage = String($('#storage_select').val() || '');
        if (storage === 'local') {
            $('#cloud_stor').hide();
        } else {
            $('#cloud_stor').show();
        }
        $('.provider-card').removeClass('active');
        $('#card_' + storage).addClass('active');
        $('#active-storage-name').text($('#storage_select option:selected').text());
    }

    function saveSetting(form) {
        if (!form) {
            return false;
        }
        const loadIndex = layer.load(2, { shade: [0.1, '#fff'] });
        $.ajax({
            type: 'POST',
            url: 'ajax.php?act=set',
            data: $(form).serialize() + '&csrf_token=' + encodeURIComponent($('[name="csrf_token"]').val() || ''),
            dataType: 'json',
            success: function (data) {
                layer.close(loadIndex);
                if (Number(data.code) === 0) {
                    layer.msg('设置保存成功！', {
                        icon: 1,
                        time: 1400
                    }, function () {
                        window.location.reload();
                    });
                } else {
                    layer.msg(data.msg, { icon: 2 });
                }
            },
            error: function () {
                layer.close(loadIndex);
                layer.msg('服务器错误', { icon: 2 });
            }
        });
        return false;
    }

    function checkURL(input) {
        let url = String($(input).val() || '');
        if (url.indexOf(' ') >= 0) {
            url = url.replace(/ /g, '');
        }
        if (url.indexOf('，') >= 0) {
            url = url.replace(/，/g, ',');
        }
        if (url.toLowerCase().indexOf('http://') === 0) {
            url = url.slice(7);
        }
        if (url.toLowerCase().indexOf('https://') === 0) {
            url = url.slice(8);
        }
        if (url.slice(url.length - 1) === '/') {
            url = url.slice(0, url.length - 1);
        }
        $(input).val(url);
    }

    function bindEvents() {
        $('select[default]').each(function () {
            $(this).val($(this).attr('default') || 0);
        });
        $('form[data-settings-form]').on('submit', function (event) {
            event.preventDefault();
            saveSetting(this);
        });
        $('#storage_select').on('change', updateStorageCards);
        $("select[name='downfile_type']").on('change', function () {
            if (String($(this).val()) === '1') {
                $('#downfile_type_form').show();
            } else {
                $('#downfile_type_form').hide();
            }
        });
        updateStorageCards();
        $("input[name='downfile_domain']").on('blur', function () {
            if (String($(this).val()) !== '') {
                checkURL(this);
            }
        });
    }

    bindEvents();

    KD.admin = KD.admin || {};
    KD.admin.setStor = {
        updateStorageCards: updateStorageCards,
        saveSetting: saveSetting,
        checkURL: checkURL
    };
})(window, document, window.jQuery);

(function (window, document) {
    'use strict';
    const input = document.getElementById('cronUrl');
    const btn = document.getElementById('copyCron');
    if (!input || !btn) return;
    input.addEventListener('click', function () {
        input.select();
    });
    btn.addEventListener('click', function () {
        const text = input.value;
        const done = function () {
            btn.innerHTML = '<i class="fa fa-check"></i> 已复制';
            setTimeout(function () { btn.innerHTML = '<i class="fa fa-clipboard"></i> 复制'; }, 1600);
        };
        const fallback = function () {
            input.removeAttribute('readonly');
            input.select();
            try { document.execCommand('copy'); done(); } catch (e) { input.setAttribute('readonly', 'readonly'); }
            input.setAttribute('readonly', 'readonly');
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, fallback);
        } else {
            fallback();
        }
    });
})(window, document);
