(function (window, document) {
  'use strict';
  const node = document.getElementById('page-data');
  if (node) {
    try {
      const data = JSON.parse(node.textContent || '{}');
      if (data && typeof data === 'object') {
        if (data.verify !== undefined) {
          window.CB_VERIFY = data.verify;
        }
        if (data.quickRegister !== undefined) {
          window.CB_QUICK_REGISTER = data.quickRegister;
        }
        if (data.inboxData !== undefined) {
          window.INBOX_DATA = data.inboxData;
        }
        if (data.emailEnabled !== undefined) {
          document.body.setAttribute('data-email-enabled', data.emailEnabled ? '1' : '0');
        }
      }
    } catch (error) {
      node.remove();
    }
  }
  const images = document.querySelectorAll('img[data-avatar-fallback]');
  Array.prototype.forEach.call(images, function (img) {
    function applyFallback() {
      const fallback = img.getAttribute('data-avatar-fallback');
      if (fallback && img.getAttribute('src') !== fallback) {
        img.setAttribute('src', fallback);
      }
    }
    img.addEventListener('error', applyFallback);
    if (img.complete && img.naturalWidth === 0) {
      applyFallback();
    }
  });
})(window, document);
