(function () {
    var counters = document.querySelectorAll('.cb-home-stat-number[data-count-to]');
    if (!counters.length) return;
    var format = function (value) {
        return Number(value).toLocaleString('en-US');
    };
    var targets = [];
    for (var i = 0; i < counters.length; i++) {
        targets.push(Number(counters[i].getAttribute('data-count-to')) || 0);
    }
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduceMotion || !window.requestAnimationFrame) {
        for (var j = 0; j < counters.length; j++) {
            counters[j].textContent = format(targets[j]);
        }
        return;
    }
    for (var k = 0; k < counters.length; k++) {
        counters[k].textContent = '0';
    }
    var duration = 1500;
    var startTime = null;
    var update = function (timestamp) {
        if (startTime === null) startTime = timestamp;
        var progress = Math.min((timestamp - startTime) / duration, 1);
        var eased = 1 - Math.pow(1 - progress, 3);
        for (var n = 0; n < counters.length; n++) {
            counters[n].textContent = format(Math.round(targets[n] * eased));
        }
        if (progress < 1) window.requestAnimationFrame(update);
    };
    window.requestAnimationFrame(update);
})();
