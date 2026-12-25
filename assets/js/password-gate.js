(function () {
  'use strict';
  document.addEventListener('click', function (event) {
    const target = event.target instanceof Element ? event.target.closest('[data-history-back]') : null;
    if (!target) return;
    event.preventDefault();
    if (window.history.length > 1) {
      window.history.back();
    } else {
      window.location.href = target.getAttribute('href') || './';
    }
  });
})();
