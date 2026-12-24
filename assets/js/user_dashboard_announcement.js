(function () {
    'use strict';
    var carousel = document.getElementById('dashboardAnnouncementCarousel');
    if (!carousel) return;

    var items = Array.prototype.slice.call(carousel.querySelectorAll('[data-announcement-item]'));
    var indicator = carousel.querySelector('[data-announcement-indicator]');
    var previous = carousel.querySelector('[data-announcement-prev]');
    var next = carousel.querySelector('[data-announcement-next]');
    var modal = document.getElementById('dashboardAnnouncementModal');
    var modalTitle = document.getElementById('dashboardAnnouncementTitle');
    var modalBadge = document.getElementById('dashboardAnnouncementBadge');
    var modalContent = document.getElementById('dashboardAnnouncementContent');
    var close = document.getElementById('dashboardAnnouncementClose');
    var confirm = document.getElementById('dashboardAnnouncementConfirm');
    var current = 0;
    var timer = null;

    function label(type) {
        return type === '3' ? '紧急公告' : (type === '2' ? '重要公告' : '系统公告');
    }
    function show(index) {
        if (!items.length) return;
        current = (index + items.length) % items.length;
        items.forEach(function (item, i) { item.classList.toggle('is-active', i === current); });
        if (indicator) indicator.textContent = (current + 1) + '/' + items.length;
    }
    function stop() { if (timer) { window.clearInterval(timer); timer = null; } }
    function start() {
        stop();
        if (items.length > 1) timer = window.setInterval(function () { show(current + 1); }, 3000);
    }
    function open() {
        var item = items[current];
        if (!item || !modal) return;
        modalTitle.textContent = item.getAttribute('data-title') || '公告';
        modalBadge.textContent = label(item.getAttribute('data-type'));
        modalBadge.className = 'dashboard-announcement-badge type-' + (item.getAttribute('data-type') || '1');
        
        modalContent.innerHTML = item.getAttribute('data-content') || '';
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        stop();
        if (close) close.focus();
    }
    function hide() {
        if (!modal) return;
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        start();
    }
    items.forEach(function (item, index) {
        item.addEventListener('click', function () { current = index; show(current); open(); });
        item.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); current = index; show(current); open(); }
        });
    });
    if (previous) previous.addEventListener('click', function () { show(current - 1); start(); });
    if (next) next.addEventListener('click', function () { show(current + 1); start(); });
    carousel.addEventListener('mouseenter', stop);
    carousel.addEventListener('mouseleave', start);
    if (close) close.addEventListener('click', hide);
    if (confirm) confirm.addEventListener('click', hide);
    if (modal) modal.addEventListener('click', function (event) { if (event.target === modal) hide(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && modal && modal.classList.contains('is-open')) hide(); });
    show(0); start();
})();