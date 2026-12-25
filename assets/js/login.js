$(document).ready(function() {
    function syncActiveFields() {
        $('.auth-input').each(function() {
            $(this).closest('.auth-field').toggleClass('is-active', $(this).val().length > 0);
        });
    }
    syncActiveFields();
    $(document).on('input change blur', '.auth-input', syncActiveFields);

    var shieldIconHtml = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path></svg><span>验证身份</span>';
    var loadingHtml = '<span class="auth-spinner" aria-hidden="true"></span><span>正在验证...</span>';

    $('#loginForm').on('submit', function(e) {
        e.preventDefault();

        var userVal = $.trim($('#login-user').val());
        var passVal = $('#login-password').val();
        $('.auth-field').removeClass('has-error');

        if (userVal === '') {
            $('#login-user').closest('.auth-field').addClass('has-error');
            layer.msg('请输入登录账号...', {icon: 0});
            $('#login-user').focus();
            return;
        }
        if (passVal === '') {
            $('#login-password').closest('.auth-field').addClass('has-error');
            layer.msg('请输入登录密码...', {icon: 0});
            $('#login-password').focus();
            return;
        }

        var submitBtn = $('#loginSubmitBtn');
        if (submitBtn.prop('disabled')) {
            return;
        }
        var formData = $(this).serialize();

        function submitLogin(payload) {
            submitBtn.prop('disabled', true).html(loadingHtml);
            var requestData = formData;
            if (payload) {
                requestData += '&verify_payload=' + encodeURIComponent(JSON.stringify(payload));
            }
            $.ajax({
                type: 'POST',
                url: 'login.php',
                data: requestData,
                dataType: 'json',
                success: function(response) {
                    if (response.code === 0) {
                        layer.msg(response.msg || '登录成功', {icon: 1, time: 900}, function() {
                            window.location.href = response.redirect || 'disk.php';
                        });
                    } else {
                        layer.msg(response.msg || '登录失败，请检查账号与密码', {icon: 2});
                        submitBtn.prop('disabled', false).html(shieldIconHtml);
                    }
                },
                error: function() {
                    layer.msg('网络连接失败，请稍后重试', {icon: 2});
                    submitBtn.prop('disabled', false).html(shieldIconHtml);
                }
            });
        }

        if (window.CBVerify && window.CBVerify.isEnabled()) {
            submitBtn.prop('disabled', true).html(loadingHtml);
            window.CBVerify.open({
                action: 'user_login',
                title: '用户登录验证',
                description: '请完成人机验证后继续登录'
            }).then(function(payload) {
                if (!payload) {
                    submitBtn.prop('disabled', false).html(shieldIconHtml);
                    return;
                }
                submitLogin(payload);
            });
        } else {
            submitLogin(null);
        }
    });

    if (window.CB_QUICK_REGISTER) {
        setTimeout(function() {
            connect(window.CB_QUICK_REGISTER, 'quick_register');
        }, 300);
    }
});

function connect(type, flow) {
    var ii = layer.load(2, {shade: [0.1, '#fff']});
    var postData = {type: type};
    if (flow) {
        postData.flow = flow;
    }
    $.ajax({
        type: 'POST',
        url: 'login.php?act=connect',
        data: postData,
        dataType: 'json',
        success: function(data) {
            layer.close(ii);
            if (data.code == 0) {
                window.location.href = data.url;
            } else {
                layer.msg(data.msg, {icon: 7});
            }
        },
        error: function(xhr) {
            layer.close(ii);
            var errorMsg = '网络错误，请稍后重试';
            try {
                var response = JSON.parse(xhr.responseText);
                if (response && response.msg) {
                    if (response.msg.indexOf('未配置') !== -1) {
                        errorMsg = '快捷登录接口未配置，请联系管理员';
                    } else if (response.msg.indexOf('来源非法') !== -1) {
                        errorMsg = '请求被拒绝，请刷新页面后重试';
                    } else {
                        errorMsg = response.msg;
                    }
                }
            } catch (e) {
                if (xhr.status === 0) {
                    errorMsg = '无法连接到服务器，请检查网络';
                } else if (xhr.status === 500) {
                    errorMsg = '服务器内部错误，请稍后重试';
                }
            }
            layer.msg(errorMsg, {icon: 2});
        }
    });
}
