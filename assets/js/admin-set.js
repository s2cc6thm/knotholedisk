(function (window, document, $) {
    'use strict';
    $('select[default]').each(function () {
        $(this).val($(this).attr('default') || 0);
    });
    function syncVerifyProviderConfig() {
        const provider = $("select[name='verify_provider']").val();
        $('[data-verify-provider]').each(function () {
            $(this).toggle($(this).attr('data-verify-provider') === provider);
        });
    }
    function saveSetting(obj) {
        const ii = layer.load(2, { shade: [0.1, '#fff'] });
        $.ajax({
            type: 'POST',
            url: 'ajax.php?act=set',
            data: $(obj).serialize() + '&csrf_token=' + encodeURIComponent($('[name="csrf_token"]').val() || ''),
            dataType: 'json',
            success: function (data) {
                layer.close(ii);
                if (data.code == 0) {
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
                layer.msg('服务器错误', { icon: 2 });
                return false;
            }
        });
        return false;
    }
    function checkResetStatus() {
        const ii = layer.load(2, { shade: [0.1, '#fff'] });
        $.ajax({
            type: 'POST',
            url: 'ajax.php?act=check_traffic_reset_status',
            data: {
                csrf_token: $('[name="csrf_token"]').val()
            },
            dataType: 'json',
            success: function (data) {
                layer.close(ii);
                if (data.code === 0) {
                    let html = '<h5>流量重置状态检查结果</h5>';
                    html += '<table class="data-table">';
                    html += '<thead><tr><th>检查项</th><th>状态</th><th>说明</th></tr></thead><tbody>';
                    html += '<tr><td>配置值</td><td>' + data.config.interval + '天</td><td>当前设置的重置周期</td></tr>';
                    html += '<tr><td>用户总数</td><td>' + data.stats.total_users + '</td><td>系统中的用户数量</td></tr>';
                    html += '<tr><td>有重置时间的用户</td><td>' + data.stats.users_with_reset + '</td><td>已设置重置基准的用户</td></tr>';
                    html += '<tr><td>最近重置</td><td>' + data.stats.last_reset + '</td><td>最近一次重置时间</td></tr>';
                    html += '</tbody></table>';
                    if (data.issues.length > 0) {
                        html += '<h5 style="color:#f0ad4e;margin-top:15px;">发现的问题：</h5><ul style="color:#92400e;">';
                        for (let i = 0; i < data.issues.length; i++) {
                            html += '<li>' + data.issues[i] + '</li>';
                        }
                        html += '</ul>';
                    } else {
                        html += '<h5 style="color:#10b981;margin-top:15px;"><i class="fa fa-check-circle"></i> 未发现问题</h5>';
                    }
                    document.getElementById('reset-status-info').innerHTML = html;
                    document.getElementById('reset-status-info').style.display = 'block';
                } else {
                    layer.msg('检查失败：' + data.msg, { icon: 2 });
                }
            },
            error: function () {
                layer.close(ii);
                layer.msg('检查失败，请稍后重试', { icon: 2 });
            }
        });
    }
    function fixResetIssues() {
        layer.confirm('确定要修复流量重置问题吗？<br>这将为所有没有重置时间的用户设置基准时间。', {
            btn: ['确定修复', '取消']
        }, function () {
            const ii = layer.load(2, { shade: [0.1, '#fff'] });
            $.ajax({
                type: 'POST',
                url: 'ajax.php?act=fix_traffic_reset',
                data: {
                    csrf_token: $('[name="csrf_token"]').val()
                },
                dataType: 'json',
                success: function (data) {
                    layer.close(ii);
                    if (data.code === 0) {
                        layer.msg('修复完成！修复了 ' + data.fixed_count + ' 个用户。', {
                            icon: 1,
                            time: 1400
                        }, function () {
                            checkResetStatus();
                        });
                    } else {
                        layer.msg('修复失败：' + data.msg, { icon: 2 });
                    }
                },
                error: function () {
                    layer.close(ii);
                    layer.msg('修复失败，请稍后重试', { icon: 2 });
                }
            });
        });
    }
    $("select[name='verify_provider']").on('change', syncVerifyProviderConfig);
    syncVerifyProviderConfig();
    $("select[name='quicklogin']").change(function () {
        if ($(this).val() == 1) {
            $('#quicklogin_config').show();
        } else {
            $('#quicklogin_config').hide();
        }
    });
    $("select[name='green_check']").change(function () {
        if ($(this).val() == 1) {
            $('#green_aliyun').show();
            $('#green_qcloud').hide();
        } else if ($(this).val() == 2) {
            $('#green_aliyun').hide();
            $('#green_qcloud').show();
        } else {
            $('#green_aliyun').hide();
            $('#green_qcloud').hide();
        }
    });
    $("select[name='green_check_porn']").change(function () {
        if ($(this).val() == 1) {
            $('#green_check_porn_').show();
        } else {
            $('#green_check_porn_').hide();
        }
    });
    $("select[name='green_check_terrorism']").change(function () {
        if ($(this).val() == 1) {
            $('#green_check_terrorism_').show();
        } else {
            $('#green_check_terrorism_').hide();
        }
    });
    window.syncVerifyProviderConfig = syncVerifyProviderConfig;
    window.saveSetting = saveSetting;
    window.checkResetStatus = checkResetStatus;
    window.fixResetIssues = fixResetIssues;
})(window, document, window.jQuery);
