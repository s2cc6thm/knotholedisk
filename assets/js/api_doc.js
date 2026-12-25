(function (window, document) {
    'use strict';
    const navLinks = document.querySelectorAll('.sidebar-nav a[href^="#"]');
    const sections = document.querySelectorAll('.api-section');
    function onSidebarLinkClick(e) {
        e.preventDefault();
        const targetId = this.getAttribute('href').substring(1);
        const target = document.getElementById(targetId);
        if (target) {
            window.scrollTo({
                top: target.offsetTop - 100,
                behavior: 'smooth'
            });
        }
    }
    function setActiveLink(link, active) {
        link.style.color = active ? '#e09145' : '#555';
        link.style.fontWeight = active ? '600' : 'normal';
        link.style.borderLeftColor = active ? '#e09145' : 'transparent';
    }
    function highlightSidebarOnScroll() {
        const scrollPos = window.scrollY + 120;
        let activeId = null;
        for (let i = 0; i < sections.length; i++) {
            const section = sections[i];
            if (section.offsetTop <= scrollPos) {
                activeId = section.id;
            }
        }
        for (let j = 0; j < navLinks.length; j++) {
            const link = navLinks[j];
            setActiveLink(link, link.getAttribute('href').substring(1) === activeId);
        }
    }
    for (let i = 0; i < navLinks.length; i++) {
        navLinks[i].addEventListener('click', onSidebarLinkClick);
    }
    window.addEventListener('scroll', highlightSidebarOnScroll);
    highlightSidebarOnScroll();
})(window, document);
