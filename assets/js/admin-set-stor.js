(function (window, document, $) {
    'use strict';

    const KD = window.KD = window.KD || {};

    function updateStorageCards() {
        const storage = String($('#storage_select').val() || '');
        if (storage === 'local' || storage === 'sae') {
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
