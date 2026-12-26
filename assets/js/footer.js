(function (window, document) {
    'use strict';
    const header = document.getElementById('cb-header');
    const darkBtn = document.getElementById('cbDarkToggle');
    const openBtn = document.getElementById('cbDrawerOpen');
    const closeBtn = document.getElementById('cbDrawerClose');
    const drawer = document.getElementById('cbMobileDrawer');
    const backdrop = document.getElementById('cbDrawerBackdrop');
    function syncScroll() {
        if (!header) return;
        if (window.scrollY > 12) {
            header.classList.add('is-scrolled');
        } else {
            header.classList.remove('is-scrolled');
        }
    }
    function syncThemeLabel() {
        if (!darkBtn) return;
        const isDark = document.documentElement.classList.contains('cb-dark');
        const label = isDark ? '切换到浅色模式' : '切换到深色模式';
        darkBtn.setAttribute('aria-label', label);
        darkBtn.setAttribute('title', label);
    }
    function closeDrawer() {
        if (drawer) drawer.classList.remove('is-open');
        if (backdrop) backdrop.classList.remove('is-open');
    }
    syncScroll();
    window.addEventListener('scroll', syncScroll, { passive: true });
    syncThemeLabel();
    if (darkBtn) {
        darkBtn.addEventListener('click', function () {
            const isDark = document.documentElement.classList.toggle('cb-dark');
            try {
                localStorage.setItem('cb_dark_mode', isDark ? '1' : '0');
            } catch (e) {}
            syncThemeLabel();
        });
    }
    if (openBtn && drawer && backdrop) {
        openBtn.addEventListener('click', function () {
            drawer.classList.add('is-open');
            backdrop.classList.add('is-open');
        });
        backdrop.addEventListener('click', closeDrawer);
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', closeDrawer);
    }
    document.addEventListener('click', function (event) {
        if (event.target instanceof Element && event.target.closest('form[data-confirm]')) return;
        const target = event.target instanceof Element ? event.target.closest('[data-confirm]') : null;
        if (!target) return;
        const message = target.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            event.stopPropagation();
        }
    });
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const message = form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            event.stopPropagation();
        }
    });
})(window, document);
