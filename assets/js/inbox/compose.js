(function (window) {
    'use strict';

    const app = window.KD && window.KD.inbox;
    if (app) {
        app.initCompose();
        app.start();
    }
})(window);
