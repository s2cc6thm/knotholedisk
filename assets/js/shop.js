$('.shop-buy-form').on('submit', function() {
    var choice = $(this).find('input[name=payment_choice]:checked').val();
    if (!choice) {
        alert('请选择支付方式');
        return false;
    }
    var parts = choice.split('_');
    $(this).find('input[name=payment_type]').val(parts[0]);
    $(this).find('input[name=payment_method]').val(parts.length > 1 ? parts[1] : '');
});
