(function (window, document, $) {
    'use strict';

    let countdown = 0;
    let countdownTimer = null;

    function bindAjaxForm(selector, loadingText, onSuccess) {
        $(selector).on('submit', function (e) {
            e.preventDefault();
            const submitBtn = $(this).find('button[type="submit"]');
            const originalText = submitBtn.html();
            submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> ' + loadingText);

            $.ajax({
                type: 'POST',
                url: 'user_center.php',
                data: $(this).serialize(),
                dataType: 'json',
                success: function (response) {
                    if (response.code === 0) {
                        if (response.new_csrf) {
                            $('input[name="csrf_token"]').val(response.new_csrf);
                        }
                        onSuccess(response);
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

    function startCodeCountdown(btnSelector) {
        countdown = 60;
        const btn = $(btnSelector);
        if (countdownTimer) clearInterval(countdownTimer);
        countdownTimer = setInterval(function () {
            countdown--;
            if (countdown <= 0) {
                clearInterval(countdownTimer);
                btn.prop('disabled', false).html('获取验证码');
            } else {
                btn.html(countdown + '秒后重试');
            }
        }, 1000);
    }

    function sendEmailCode(inputSelector, btnSelector, action) {
        const email = $(inputSelector).val();
        if (!email) {
            layer.msg('请输入邮箱地址', { icon: 2 });
            return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            layer.msg('邮箱格式不正确', { icon: 2 });
            return;
        }
        const btn = $(btnSelector);
        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 发送中...');

        $.ajax({
            type: 'POST',
            url: 'user_center.php',
            data: { action: action, email: email, csrf_token: $('input[name="csrf_token"]').val() },
            dataType: 'json',
            success: function (response) {
                if (response.code === 0) {
                    layer.msg(response.msg, { icon: 1 });
                    startCodeCountdown(btnSelector);
                } else {
                    layer.msg(response.msg, { icon: 2 });
                    btn.prop('disabled', false).html('获取验证码');
                }
            },
            error: function () {
                layer.msg('网络错误，请稍后重试', { icon: 2 });
                btn.prop('disabled', false).html('获取验证码');
            }
        });
    }

    function bindSocial(type) {
        const ii = layer.load(2, { shade: [0.1, '#fff'] });
        $.ajax({
            type: 'POST',
            url: 'login.php?act=connect',
            data: { type: type, bind_mode: 'bind', csrf_token: $('input[name="csrf_token"]').val() },
            dataType: 'json',
            success: function (res) {
                layer.close(ii);
                if (res.code === 0) {
                    window.location.href = res.url;
                } else {
                    layer.msg(res.msg, { icon: 2 });
                }
            },
            error: function () {
                layer.close(ii);
                layer.msg('网络错误，请稍后重试', { icon: 2 });
            }
        });
    }

    function unbindSocial(type) {
        layer.confirm('确定要解绑' + (type === 'qq' ? 'QQ' : '微信') + '账号吗？', { icon: 3, title: '提示' }, function (index) {
            $.ajax({
                type: 'POST',
                url: 'user_center.php',
                data: { action: 'unbind_social', social_type: type, csrf_token: $('input[name="csrf_token"]').val() },
                dataType: 'json',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg(res.msg, { icon: 1 }, function () {
                            location.reload();
                        });
                    } else {
                        layer.msg(res.msg, { icon: 2 });
                    }
                },
                error: function () {
                    layer.msg('网络错误，请稍后重试', { icon: 2 });
                }
            });
            layer.close(index);
        });
    }

    function sendBindCode() {
        sendEmailCode('#bindEmail', '#btnSendBindCode', 'send_bind_code');
    }

    function sendUnbindCode() {
        sendEmailCode('#unbindEmail', '#btnSendUnbindCode', 'send_unbind_code');
    }

    function startBindCountdown() {
        startCodeCountdown('#btnSendBindCode');
    }

    function startUnbindCountdown() {
        startCodeCountdown('#btnSendUnbindCode');
    }

    $(document).ready(function () {
        $('.security-tabs button').on('click', function () {
            $('.security-tabs button').removeClass('active');
            $(this).addClass('active');
            $('.security-tab-content').removeClass('active');
            $('#' + $(this).data('tab')).addClass('active');
        });

        $('#btnSendBindCode').on('click', sendBindCode);
        $('#btnSendUnbindCode').on('click', sendUnbindCode);
        $('.social-btn').on('click', function () {
            const action = String($(this).data('social-action') || '');
            const type = String($(this).data('social-type') || '');
            if (action === 'bind') {
                bindSocial(type);
            } else if (action === 'unbind') {
                unbindSocial(type);
            }
        });

        bindAjaxForm('#profileForm', '保存中...', function (response) {
            layer.msg(response.msg, { icon: 1 });
        });
        bindAjaxForm('#passwordForm', '修改中...', function (response) {
            layer.msg(response.msg, { icon: 1 }, function () {
                if (response.redirect) window.location.href = response.redirect;
            });
        });
        bindAjaxForm('#redeemForm', '兑换中...', function (response) {
            layer.msg(response.msg, { icon: 1 });
            setTimeout(function () { location.reload(); }, 1500);
        });
        bindAjaxForm('#bindEmailForm', '绑定中...', function (response) {
            layer.msg(response.msg, { icon: 1 }, function () { location.reload(); });
        });
        bindAjaxForm('#unbindEmailForm', '解绑中...', function (response) {
            layer.msg(response.msg, { icon: 1 }, function () { location.reload(); });
        });

        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('tab') === 'redeem') {
            const redeemSection = $('#redeemForm').closest('.section-card');
            if (redeemSection.length) {
                setTimeout(function () {
                    $('html, body').animate({ scrollTop: redeemSection.offset().top - 80 }, 300);
                }, 100);
            }
        }
    });

    window.bindSocial = bindSocial;
    window.unbindSocial = unbindSocial;
    window.sendBindCode = sendBindCode;
    window.sendUnbindCode = sendUnbindCode;
    window.startBindCountdown = startBindCountdown;
    window.startUnbindCountdown = startUnbindCountdown;
})(window, document, window.jQuery);
