(function (window, document, $) {
    'use strict';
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
