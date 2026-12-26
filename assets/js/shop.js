(function () {
  'use strict';
  document.addEventListener('submit', function (event) {
    const form = event.target instanceof Element ? event.target.closest('.shop-buy-form') : null;
    if (!form) return;
    if (!form.querySelector('input[name=payment_choice]')) return;
    const choice = form.querySelector('input[name=payment_choice]:checked');
    if (!choice) {
      event.preventDefault();
      window.alert('请选择支付方式');
      return;
    }
    const parts = choice.value.split('_');
    const typeInput = form.querySelector('input[name=payment_type]');
    const methodInput = form.querySelector('input[name=payment_method]');
    if (typeInput) typeInput.value = parts[0];
    if (methodInput) methodInput.value = parts.length > 1 ? parts[1] : '';
  }, true);
})();
