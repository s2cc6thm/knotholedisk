(function () {
  'use strict';
  const root = document.getElementById('toast-redirect');
  if (!root || typeof window.layer === 'undefined') return;
  const message = root.getAttribute('data-message') || '';
  const url = root.getAttribute('data-url') || './';
  const icon = parseInt(root.getAttribute('data-icon') || '1', 10);
  const duration = parseInt(root.getAttribute('data-duration') || '900', 10);
  window.layer.msg(message, { icon: icon, time: duration }, function () {
    window.location.href = url;
  });
})();
