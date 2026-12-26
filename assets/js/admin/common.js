(function (window, document) {
    'use strict';
    const nodes = document.querySelectorAll('script[type="application/json"][data-global]');
    Array.prototype.forEach.call(nodes, function (node) {
        const name = node.getAttribute('data-global');
        if (!name) return;
        try {
            window[name] = JSON.parse(node.textContent || 'null');
        } catch (e) {
            window[name] = null;
        }
    });
})(window, document);

(function (window, document) {
    'use strict';
    const node = document.getElementById('admin-alert-data');
    if (!node) return;
    let data = {};
    try {
        data = JSON.parse(node.textContent || '{}');
    } catch (e) {
        data = {};
    }
    window.alert(data.message || '');
    if (data.back) {
        window.history.back();
        return;
    }
    if (data.redirect) {
        window.location.href = data.redirect;
    }
})(window, document);

(function (window, document) {
    'use strict';
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    function toggleSubmenu(element) {
        const parent = element.closest('.has-submenu');
        if (!parent) return;
        document.querySelectorAll('.has-submenu.open').forEach(function (item) {
            if (item !== parent) {
                item.classList.remove('open');
            }
        });
        parent.classList.toggle('open');
    }
    function setActiveItem(item) {
        if (!item) return;
        document.querySelectorAll('.sidebar-item.active').forEach(function (activeItem) {
            if (activeItem !== item) {
                activeItem.classList.remove('active');
            }
        });
        item.classList.add('active');
    }
    function toggleSidebar() {
        if (!sidebar || !overlay) {
            return;
        }
        if (window.innerWidth <= 991) {
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        } else {
            document.body.classList.toggle('sidebar-collapsed');
            localStorage.setItem('sidebar_collapsed', document.body.classList.contains('sidebar-collapsed'));
        }
    }
    function closeMobileSidebar() {
        if (!sidebar || !overlay) {
            return;
        }
        sidebar.classList.remove('show');
        overlay.classList.remove('show');
    }
    document.addEventListener('click', function (event) {
        if (event.target instanceof Element && event.target.closest('form[data-confirm]')) {
            return;
        }
        const target = event.target instanceof Element ? event.target.closest('[data-confirm]') : null;
        if (!target) {
            return;
        }
        const message = target.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            event.stopPropagation();
        }
    });
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        const message = form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            event.stopPropagation();
        }
    });
    document.addEventListener('DOMContentLoaded', function () {
        const sidebarToggle = document.getElementById('sidebarToggle');
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', toggleSidebar);
        }
        if (overlay) {
            overlay.addEventListener('click', closeMobileSidebar);
        }
        if (!sidebar) {
            return;
        }
        if (window.innerWidth > 991) {
            const isCollapsed = localStorage.getItem('sidebar_collapsed') === 'true';
            if (isCollapsed) {
                document.body.classList.add('sidebar-collapsed');
            }
        }
        document.querySelectorAll('.has-submenu').forEach(function (item) {
            if (item.classList.contains('active') || item.querySelector('.submenu .active')) {
                item.classList.add('active', 'open');
            }
        });
        const nav = document.querySelector('.sidebar-nav');
        if (nav) {
            const savedScrollTop = sessionStorage.getItem('admin_sidebar_scroll_top');
            if (savedScrollTop !== null) {
                nav.scrollTop = parseInt(savedScrollTop, 10) || 0;
            }
            nav.querySelectorAll('a[href]').forEach(function (link) {
                if (!link.hasAttribute('data-submenu-toggle')) {
                    link.addEventListener('click', function () {
                        sessionStorage.setItem('admin_sidebar_scroll_top', String(nav.scrollTop));
                        localStorage.setItem('sidebar_collapsed', document.body.classList.contains('sidebar-collapsed'));
                    });
                }
            });
        }
        const hasSubmenuItems = document.querySelectorAll('.has-submenu');
        hasSubmenuItems.forEach(function (item) {
            const link = item.querySelector('.sidebar-link');
            if (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    setActiveItem(item);
                    toggleSubmenu(link);
                });
            }
        });
        if (!overlay) {
            return;
        }
        let resizeTimer;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                if (window.innerWidth > 991) {
                    sidebar.classList.remove('show');
                    overlay.classList.remove('show');
                } else {
                    document.body.classList.remove('sidebar-collapsed');
                }
            }, 250);
        });
    });
})(window, document);
