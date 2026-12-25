(function (window, document, $) {
    'use strict';
    $('select[default]').each(function () {
        $(this).val($(this).attr('default') || 0);
    });
    function updateStorageCards() {
        const storage = $('#storage_select').val();
        if (storage == 'local' || storage == 'sae') {
            $('#cloud_stor').hide();
        } else {
            $('#cloud_stor').show();
        }
        $('.provider-card').removeClass('active');
        $('#card_' + storage).addClass('active');
        $('#active-storage-name').text($('#storage_select option:selected').text());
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
    function checkURL(obj) {
        let url = $(obj).val();
        if (url.indexOf(' ') >= 0) {
            url = url.replace(/ /g, '');
        }
        if (url.indexOf('，') >= 0) {
            url = url.replace(/，/g, ',');
        }
        if (url.toLowerCase().indexOf('http://') == 0) {
            url = url.slice(7);
        }
        if (url.toLowerCase().indexOf('https://') == 0) {
            url = url.slice(8);
        }
        if (url.slice(url.length - 1) == '/') {
            url = url.slice(0, url.length - 1);
        }
        $(obj).val(url);
    }
    $('#storage_select').change(updateStorageCards);
    $("select[name='downfile_type']").change(function () {
        if ($(this).val() == '1') {
            $('#downfile_type_form').show();
        } else {
            $('#downfile_type_form').hide();
        }
    });
    updateStorageCards();
    $("input[name='downfile_domain']").blur(function () {
        if ($(this).val() != '') {
            checkURL(this);
        }
    });
    window.updateStorageCards = updateStorageCards;
    window.saveSetting = saveSetting;
    window.checkURL = checkURL;
})(window, document, window.jQuery);
