
(function() {
    var sidebar = document.getElementById('adminSidebar');
    var overlay = document.getElementById('sidebarOverlay');

    function toggleSubmenu(element) {
        var parent = element.closest('.has-submenu');
        if (!parent) return;


        document.querySelectorAll('.has-submenu.open').forEach(function(item) {
            if (item !== parent) {
                item.classList.remove('open');
            }
        });


        parent.classList.toggle('open');
    }

    function setActiveItem(item) {
        if (!item) return;
        document.querySelectorAll('.sidebar-item.active').forEach(function(activeItem) {
            if (activeItem !== item) {
                activeItem.classList.remove('active');
            }
        });
        item.classList.add('active');
    }

    function toggleSidebar() {
        if (window.innerWidth <= 991) {
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        } else {
            document.body.classList.toggle('sidebar-collapsed');
            localStorage.setItem('sidebar_collapsed', document.body.classList.contains('sidebar-collapsed'));
        }
    }

    function closeMobileSidebar() {
        sidebar.classList.remove('show');
        overlay.classList.remove('show');
    }

    document.addEventListener('DOMContentLoaded', function() {
        var sidebarToggle = document.getElementById('sidebarToggle');

        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', toggleSidebar);
        }

        if (overlay) {
            overlay.addEventListener('click', closeMobileSidebar);
        }


        if (window.innerWidth > 991) {
            var isCollapsed = localStorage.getItem('sidebar_collapsed') === 'true';
            if (isCollapsed) {
                document.body.classList.add('sidebar-collapsed');
            }
        }

        document.querySelectorAll('.has-submenu.active').forEach(function(item) {
            item.classList.add('open');
        });

        var nav = document.querySelector('.sidebar-nav');
        if (nav) {
            var savedScrollTop = sessionStorage.getItem('admin_sidebar_scroll_top');
            if (savedScrollTop !== null) {
                nav.scrollTop = parseInt(savedScrollTop, 10) || 0;
            }
            nav.querySelectorAll('a[href]').forEach(function(link) {
                if (link.getAttribute('href') !== 'javascript:void(0);') {
                    link.addEventListener('click', function() {
                        sessionStorage.setItem('admin_sidebar_scroll_top', String(nav.scrollTop));
                        localStorage.setItem('sidebar_collapsed', document.body.classList.contains('sidebar-collapsed'));
                    });
                }
            });
        }


        var hasSubmenuItems = document.querySelectorAll('.has-submenu');
        hasSubmenuItems.forEach(function(item) {
            var link = item.querySelector('.sidebar-link');
            if (link) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    setActiveItem(item);
                    toggleSubmenu(link);
                });
            }
        });


        var resizeTimer;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                if (window.innerWidth > 991) {
                    sidebar.classList.remove('show');
                    overlay.classList.remove('show');
                } else {
                    document.body.classList.remove('sidebar-collapsed');
                }
            }, 250);
        });
    });
})();
