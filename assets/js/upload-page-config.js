(function () {
  'use strict';
  const node = document.getElementById('upload-page-config');
  if (!node) return;
  try {
    const config = JSON.parse(node.textContent || '{}');
    window.uploadCompleteRedirect = config.redirect || 'tour/index.php';
  } catch (error) {
    window.uploadCompleteRedirect = 'tour/index.php';
  }
})();
