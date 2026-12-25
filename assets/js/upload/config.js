(function (window) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const node = document.getElementById('upload-page-config');
    let redirect = 'tour/index.php';
    if (node) {
        try {
            const config = JSON.parse(node.textContent || '{}');
            redirect = config.redirect || 'tour/index.php';
        } catch (error) {
            redirect = 'tour/index.php';
        }
    }
    KD.uploadConfig = { redirect: redirect };
})(window);
