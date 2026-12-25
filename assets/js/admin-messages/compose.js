(function (window) {
    'use strict';

    const app = window.KD && window.KD.adminMessages;
    if (app) {
        app.initCompose();
        app.start();
    }
})(window);
