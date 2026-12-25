(function () {
  'use strict';
  $(function () {
    $('#redeemForm').on('submit', function (event) {
      event.preventDefault();
      const form = $(this);
      const submitBtn = $('#submitBtn');
      const originalText = submitBtn.html();
      submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 兑换中...');
      $.ajax({
        type: 'POST',
        url: form.attr('action') || 'ajax.php?act=redeem_card',
        data: form.serialize(),
        dataType: 'json',
        success: function (response) {
          if (response.code === 0) {
            layer.msg(response.msg, { icon: 1 });
            $('input[name="csrf_token"]').val(response.new_csrf || '');
            setTimeout(function () { window.location.reload(); }, 1500);
          } else {
            layer.msg(response.msg, { icon: 2 });
            submitBtn.prop('disabled', false).html(originalText);
          }
        },
        error: function () {
          layer.msg('网络错误，请稍后重试', { icon: 2 });
          submitBtn.prop('disabled', false).html(originalText);
        }
      });
    });
  });
})();
