(function () {
    'use strict';
    try {
        if (localStorage.getItem('cb_dark_mode') === '1') {
            document.documentElement.classList.add('cb-dark');
        }
    } catch (error) {
        document.documentElement.classList.remove('cb-dark');
    }
    function init() {
        const header = document.getElementById('cb-header');
        const darkBtn = document.getElementById('cbDarkToggle');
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
        syncScroll();
        window.addEventListener('scroll', syncScroll, { passive: true });
        syncThemeLabel();
        if (darkBtn) {
            darkBtn.addEventListener('click', function () {
                const isDark = document.documentElement.classList.toggle('cb-dark');
                try {
                    localStorage.setItem('cb_dark_mode', isDark ? '1' : '0');
                } catch (error) {
                }
                syncThemeLabel();
            });
        }
        const toggleBtn = document.getElementById('installPwdToggle');
        const pwdInput = document.getElementById('installDbPwd');
        if (toggleBtn && pwdInput) {
            toggleBtn.addEventListener('click', function () {
                const isHidden = pwdInput.type === 'password';
                pwdInput.type = isHidden ? 'text' : 'password';
                toggleBtn.setAttribute('aria-label', isHidden ? '隐藏密码' : '显示密码');
                toggleBtn.setAttribute('title', isHidden ? '隐藏密码' : '显示密码');
                const icon = toggleBtn.querySelector('i');
                if (icon) {
                    icon.className = isHidden ? 'fa fa-eye-slash' : 'fa fa-eye';
                }
            });
        }
        const dbForm = document.getElementById('installDbForm');
        if (dbForm) {
            dbForm.addEventListener('submit', function () {
                const submitBtn = dbForm.querySelector('button[type="submit"]');
                if (!submitBtn || submitBtn.disabled) return;
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="cb-install-spinner" aria-hidden="true"></span><span>正在检测连接...</span>';
            });
        }
        const forceInstallLink = document.getElementById('installForceBtn');
        if (forceInstallLink) {
            forceInstallLink.addEventListener('click', function (event) {
                if (!window.confirm('全新安装将会清空现有数据表并重新初始化，是否继续？')) {
                    event.preventDefault();
                }
            });
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
