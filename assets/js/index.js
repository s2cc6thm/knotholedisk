(function () {
  'use strict';
  const counters = document.querySelectorAll('.cb-home-stat-number[data-count-to]');
  if (!counters.length) return;
  const format = function (value) {
    return Number(value).toLocaleString('en-US');
  };
  const targets = [];
  for (let i = 0; i < counters.length; i++) {
    targets.push(Number(counters[i].getAttribute('data-count-to')) || 0);
  }
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduceMotion || !window.requestAnimationFrame) {
    for (let j = 0; j < counters.length; j++) {
      counters[j].textContent = format(targets[j]);
    }
    return;
  }
  for (let k = 0; k < counters.length; k++) {
    counters[k].textContent = '0';
  }
  const duration = 1500;
  let startTime = null;
  const update = function (timestamp) {
    if (startTime === null) startTime = timestamp;
    const progress = Math.min((timestamp - startTime) / duration, 1);
    const eased = 1 - Math.pow(1 - progress, 3);
    for (let n = 0; n < counters.length; n++) {
      counters[n].textContent = format(Math.round(targets[n] * eased));
    }
    if (progress < 1) window.requestAnimationFrame(update);
  };
  window.requestAnimationFrame(update);
})();
