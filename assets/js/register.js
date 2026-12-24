var countdown = 0;
var countdownTimer = null;

function sendRegisterCode() {
    if (!emailEnabled) {
        layer.msg('邮件功能未启用', {icon: 2});
        return;
    }

    var email = $.trim($('input[name="email"]').val());

    if (!email) {
        layer.msg('请输入邮箱地址', {icon: 2});
        $('input[name="email"]').focus();
        return;
    }

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        layer.msg('邮箱格式不正确', {icon: 2});
        $('input[name="email"]').focus();
        return;
    }

    var btn = $('#btnSendCode');

    function requestCode(payload) {
        btn.prop('disabled', true).html('发送中...');
        var data = {action: 'send_code', email: email};
        if (payload) {
            data.verify_payload = JSON.stringify(payload);
        }
        $.ajax({
            type: 'POST',
            url: 'register.php',
            data: data,
            dataType: 'json',
            success: function(response) {
                if (response.code === 0) {
                    layer.msg(response.msg, {icon: 1});
                    startCountdown();
                } else {
                    layer.msg(response.msg, {icon: 2});
                    btn.prop('disabled', false).html('获取验证码');
                }
            },
            error: function() {
                layer.msg('网络错误，请稍后重试', {icon: 2});
                btn.prop('disabled', false).html('获取验证码');
            }
        });
    }

    if (window.CBVerify && window.CBVerify.isEnabled()) {
        btn.prop('disabled', true).html('请完成验证...');
        window.CBVerify.open({
            action: 'register_code',
            title: '获取验证码验证',
            description: '请完成人机验证后发送邮箱验证码'
        }).then(function(payload) {
            if (!payload) {
                btn.prop('disabled', false).html('获取验证码');
                return;
            }
            requestCode(payload);
        });
    } else {
        requestCode(null);
    }
}

function startCountdown() {
    countdown = 60;
    var btn = $('#btnSendCode');

    countdownTimer = setInterval(function() {
        countdown--;
        if (countdown <= 0) {
            clearInterval(countdownTimer);
            btn.prop('disabled', false).html('获取验证码');
        } else {
            btn.html(countdown + 's 后重试');
        }
    }, 1000);
}

$(document).ready(function() {
    function syncActiveFields() {
        $('.auth-input').each(function() {
            $(this).closest('.auth-field').toggleClass('is-active', $(this).val().length > 0);
        });
    }
    syncActiveFields();
    $(document).on('input change blur', '.auth-input', syncActiveFields);

    var defaultBtnHtml = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path></svg><span>创建账户</span>';
    var loadingBtnHtml = '<span class="auth-spinner" aria-hidden="true"></span><span>正在创建...</span>';

    $('#registerForm').on('submit', function(e) {
        e.preventDefault();

        var formData = $(this).serialize();
        var submitBtn = $(this).find('button[type="submit"]');
        $('.auth-field').removeClass('has-error');

        var username = $.trim($('input[name="username"]').val());
        if (!/^[a-zA-Z0-9_]{4,20}$/.test(username)) {
            $('input[name="username"]').closest('.auth-field').addClass('has-error');
            layer.msg('用户名必须为4-20位字母、数字或下划线', {icon: 2});
            $('input[name="username"]').focus();
            return;
        }

        var password = $('input[name="password"]').val();
        var confirmPassword = $('input[name="confirm_password"]').val();
        if (password.length < 6) {
            $('input[name="password"]').closest('.auth-field').addClass('has-error');
            layer.msg('密码长度不能少于6位', {icon: 2});
            $('input[name="password"]').focus();
            return;
        }
        if (password !== confirmPassword) {
            $('input[name="confirm_password"]').closest('.auth-field').addClass('has-error');
            layer.msg('两次输入的密码不一致', {icon: 2});
            $('input[name="confirm_password"]').focus();
            return;
        }

        if (emailEnabled) {
            var email = $.trim($('input[name="email"]').val());
            if (!email) {
                $('input[name="email"]').closest('.auth-field').addClass('has-error');
                layer.msg('请输入邮箱地址', {icon: 2});
                $('input[name="email"]').focus();
                return;
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                $('input[name="email"]').closest('.auth-field').addClass('has-error');
                layer.msg('邮箱格式不正确', {icon: 2});
                $('input[name="email"]').focus();
                return;
            }

            var emailCode = $.trim($('input[name="email_code"]').val());
            if (!emailCode) {
                $('input[name="email_code"]').closest('.auth-field').addClass('has-error');
                layer.msg('请输入邮箱验证码', {icon: 2});
                $('input[name="email_code"]').focus();
                return;
            }
        }

        submitBtn.prop('disabled', true).html(loadingBtnHtml);

        $.ajax({
            type: 'POST',
            url: 'register.php',
            data: formData,
            dataType: 'json',
            success: function(response) {
                if (response.code === 0) {
                    layer.msg(response.msg, {icon: 1, time: 1200}, function() {
                        window.location.href = 'login.php';
                    });
                } else {
                    layer.msg(response.msg, {icon: 2});
                    submitBtn.prop('disabled', false).html(defaultBtnHtml);
                }
            },
            error: function() {
                layer.msg('网络错误，请稍后重试', {icon: 2});
                submitBtn.prop('disabled', false).html(defaultBtnHtml);
            }
        });
    });

    $('input[name="username"]').on('blur', function() {
        var username = $.trim($(this).val());
        if (username.length >= 4 && /^[a-zA-Z0-9_]+$/.test(username)) {
            checkUsername(username);
        } else {
            $('#usernameHint').removeClass('text-danger text-success').text('4-20位字母、数字或下划线，注册后不可修改');
        }
    });
});

function checkUsername(username) {
    $.ajax({
        type: 'POST',
        url: 'register.php',
        data: {check_username: username},
        dataType: 'json',
        success: function(response) {
            if (response.available === false) {
                $('#usernameHint').removeClass('text-success').addClass('text-danger').text('该用户名已被占用');
            } else {
                $('#usernameHint').removeClass('text-danger').addClass('text-success').text('该用户名可以使用');
            }
        }
    });
}
