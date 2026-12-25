(function (window, document, $) {
    'use strict';
    function loadIpSourceData() {
        const status = $('#ip-detection-status');
        status.removeClass('is-error is-success').html('<i class="fa fa-circle-o-notch fa-spin"></i> 正在检测请求地址…');
        $('#ip-refresh-button').prop('disabled', true);
        $.ajax({ type: 'GET', url: 'ajax.php?act=iptype', dataType: 'json' }).done(function (data) {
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
    window.loadIpSourceData = loadIpSourceData;
})(window, document, window.jQuery);
