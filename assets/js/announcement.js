(function (window, document) {
    'use strict';

    var CONFIG = {
        cookieName: 'announcement_closed',
        cookieExpireHours: 1,
        overlaySelector: 'announcementOverlay',
        modalSelector: 'announcementModal',
        closeDuration: 280,
        version: '3.0.0'
    };

    var currentElements = null;
    var isModalOpen = false;
    var lastFocusedElement = null;
    var previousBodyOverflow = '';

    function setCookie(name, value, hours) {
        var expires = '';
        if (hours) {
            var date = new Date();
            date.setTime(date.getTime() + (hours * 60 * 60 * 1000));
            expires = '; expires=' + date.toUTCString();
        }
        var secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = name + '=' + encodeURIComponent(value) + expires + '; path=/; SameSite=Lax' + secure;
    }

    function getCookie(name) {
        var nameEQ = name + '=';
        var cookies = document.cookie.split(';');
        for (var i = 0; i < cookies.length; i++) {
            var cookie = cookies[i];
            while (cookie.charAt(0) === ' ') {
                cookie = cookie.substring(1);
            }
            if (cookie.indexOf(nameEQ) === 0) {
                return decodeURIComponent(cookie.substring(nameEQ.length));
            }
        }
        return null;
    }

    function shouldShowAnnouncement() {
        return !getCookie(CONFIG.cookieName);
    }

    function escapeHtml(text) {
        if (typeof text !== 'string') {
            return '';
        }
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function containsHtmlTags(str) {
        return typeof str === 'string' && /<[^>]+>/.test(str);
    }

    function processContent(content) {
        if (typeof content !== 'string' || content.trim() === '') {
            return '';
        }
        if (containsHtmlTags(content)) {
            return content;
        }
        return escapeHtml(content).replace(/\r\n|\r|\n/g, '<br>');
    }

    function detectDevice() {
        var width = window.innerWidth || document.documentElement.clientWidth;
        if (width < 480) {
            return 'mobile';
        }
        if (width < 768) {
            return 'tablet';
        }
        return 'desktop';
    }

    function removeExistingModal() {
        var existingOverlay = document.getElementById(CONFIG.overlaySelector);
        if (existingOverlay && existingOverlay.parentNode) {
            existingOverlay.parentNode.removeChild(existingOverlay);
        }
        var existingModal = document.getElementById(CONFIG.modalSelector);
        if (existingModal && existingModal.parentNode) {
            existingModal.parentNode.removeChild(existingModal);
        }
        document.removeEventListener('keydown', handleKeydown);
        currentElements = null;
    }

    function getFocusableElements(modal) {
        var selector = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
        var nodes = modal.querySelectorAll(selector);
        var focusable = [];
        for (var i = 0; i < nodes.length; i++) {
            var node = nodes[i];
            if (!node.disabled && node.offsetParent !== null) {
                focusable.push(node);
            }
        }
        return focusable;
    }

    function handleKeydown(event) {
        if (!isModalOpen || !currentElements) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
            return;
        }
        if (event.key === 'Tab') {
            var focusable = getFocusableElements(currentElements.modal);
            if (!focusable.length) {
                event.preventDefault();
                return;
            }
            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            var active = document.activeElement;
            var inside = focusable.indexOf(active) !== -1;
            if (event.shiftKey && (!inside || active === first)) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (!inside || active === last)) {
                event.preventDefault();
                first.focus();
            }
        }
    }

    function createModal(title, content, options) {
        options = options || {};

        removeExistingModal();

        var overlay = document.createElement('div');
        overlay.className = 'announcement-overlay';
        overlay.id = CONFIG.overlaySelector;

        var modal = document.createElement('div');
        modal.className = 'announcement-modal';
        modal.id = CONFIG.modalSelector;
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'announcementTitle');
        modal.tabIndex = -1;

        if (options.type === 'important') {
            modal.classList.add('important');
        } else if (options.type === 'success') {
            modal.classList.add('success');
        }

        var header = document.createElement('div');
        header.className = 'announcement-header';

        var badge = document.createElement('span');
        badge.className = 'announcement-badge';
        badge.setAttribute('aria-hidden', 'true');
        badge.innerHTML = '<i class="fa fa-bullhorn"></i>';

        var heading = document.createElement('div');
        heading.className = 'announcement-heading';

        var titleEl = document.createElement('h3');
        titleEl.className = 'announcement-title';
        titleEl.id = 'announcementTitle';
        titleEl.textContent = title || '系统公告';

        var closeBtn = document.createElement('button');
        closeBtn.className = 'announcement-close';
        closeBtn.type = 'button';
        closeBtn.setAttribute('aria-label', '关闭公告');
        closeBtn.innerHTML = '<i class="fa fa-times" aria-hidden="true"></i>';
        closeBtn.addEventListener('click', function () {
            closeModal();
        });

        heading.appendChild(titleEl);
        header.appendChild(badge);
        header.appendChild(heading);
        header.appendChild(closeBtn);

        var body = document.createElement('div');
        body.className = 'announcement-body';

        var contentEl = document.createElement('div');
        contentEl.className = 'announcement-content';
        contentEl.innerHTML = processContent(content || '');

        body.appendChild(contentEl);

        var footer = document.createElement('div');
        footer.className = 'announcement-footer';

        var dontShowLabel = document.createElement('label');
        dontShowLabel.className = 'announcement-dont-show';

        var checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.id = 'announcementDontShow';
        checkbox.setAttribute('aria-label', CONFIG.cookieExpireHours + '小时内不再显示此公告');

        var checkboxText = document.createTextNode(CONFIG.cookieExpireHours + '小时内不再提示');

        dontShowLabel.appendChild(checkbox);
        dontShowLabel.appendChild(checkboxText);

        var confirmBtn = document.createElement('button');
        confirmBtn.className = 'announcement-btn';
        confirmBtn.type = 'button';
        confirmBtn.textContent = '我知道了';
        confirmBtn.addEventListener('click', function () {
            closeModal();
        });

        footer.appendChild(dontShowLabel);
        footer.appendChild(confirmBtn);

        modal.appendChild(header);
        modal.appendChild(body);
        modal.appendChild(footer);
        overlay.appendChild(modal);

        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                closeModal();
            }
        });

        document.body.appendChild(overlay);

        currentElements = { overlay: overlay, modal: modal };

        return currentElements;
    }

    function showModal(title, content, options) {
        if (isModalOpen) {
            return;
        }

        options = options || {};

        if (!options.forceShow && !shouldShowAnnouncement()) {
            return;
        }

        lastFocusedElement = document.activeElement;
        previousBodyOverflow = document.body.style.overflow;

        var elements = createModal(title, content, options);

        void elements.overlay.offsetWidth;

        elements.overlay.classList.add('active');
        isModalOpen = true;

        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', handleKeydown);

        setTimeout(function () {
            if (elements.modal && typeof elements.modal.focus === 'function') {
                elements.modal.focus();
            }
        }, 120);

        if (typeof options.onShow === 'function') {
            options.onShow();
        }
    }

    function closeModal(callback) {
        if (!isModalOpen || !currentElements) {
            if (typeof callback === 'function') {
                callback();
            }
            return;
        }

        var elements = currentElements;
        var checkbox = elements.modal.querySelector('#announcementDontShow');

        if (checkbox && checkbox.checked) {
            setCookie(CONFIG.cookieName, 'true', CONFIG.cookieExpireHours);
        }

        isModalOpen = false;
        currentElements = null;
        document.removeEventListener('keydown', handleKeydown);
        elements.overlay.classList.remove('active');

        setTimeout(function () {
            if (elements.overlay && elements.overlay.parentNode) {
                elements.overlay.parentNode.removeChild(elements.overlay);
            }
            if (!isModalOpen) {
                document.body.style.overflow = previousBodyOverflow;
            }
            if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
                lastFocusedElement.focus();
            }
            lastFocusedElement = null;
            if (typeof callback === 'function') {
                callback();
            }
        }, CONFIG.closeDuration);
    }

    function init(options) {
        options = options || {};

        if (options.expireHours && typeof options.expireHours === 'number') {
            CONFIG.cookieExpireHours = options.expireHours;
        }

        if (options.cookieName && typeof options.cookieName === 'string') {
            CONFIG.cookieName = options.cookieName;
        }

        if (options.forceShow) {
            setCookie(CONFIG.cookieName, '', -1);
        }

        if (typeof options.content !== 'string' || options.content.trim() === '') {
            return;
        }

        function show() {
            showModal(options.title, options.content, {
                type: options.type || 'normal',
                forceShow: options.forceShow,
                onShow: options.onShow,
                onClose: options.onClose
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', show);
        } else {
            setTimeout(show, 0);
        }
    }

    function reset() {
        setCookie(CONFIG.cookieName, '', -1);
    }

    function getVersion() {
        return CONFIG.version;
    }

    function isOpen() {
        return isModalOpen;
    }

    window.AnnouncementModal = {
        init: init,
        show: showModal,
        close: closeModal,
        reset: reset,
        getVersion: getVersion,
        isOpen: isOpen,
        getDevice: detectDevice
    };

})(window, document);
