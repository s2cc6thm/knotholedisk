(function (window, document) {
    'use strict';
    const KD = window.KD = window.KD || {};

    const CONFIG = {
        cookieName: 'announcement_closed',
        cookieExpireHours: 1,
        overlaySelector: 'announcementOverlay',
        modalSelector: 'announcementModal',
        closeDuration: 280,
        version: '3.0.0'
    };

    let currentElements = null;
    let isModalOpen = false;
    let lastFocusedElement = null;
    let previousBodyOverflow = '';

    function setCookie(name, value, hours) {
        let expires = '';
        if (hours) {
            const date = new Date();
            date.setTime(date.getTime() + (hours * 60 * 60 * 1000));
            expires = '; expires=' + date.toUTCString();
        }
        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = name + '=' + encodeURIComponent(value) + expires + '; path=/; SameSite=Lax' + secure;
    }

    function getCookie(name) {
        const nameEQ = name + '=';
        const cookies = document.cookie.split(';');
        for (let i = 0; i < cookies.length; i++) {
            const cookie = cookies[i].trimStart();
            if (cookie.indexOf(nameEQ) === 0) {
                return decodeURIComponent(cookie.substring(nameEQ.length));
            }
        }
        return null;
    }

    function shouldShowAnnouncement() {
        return !getCookie(CONFIG.cookieName);
    }

    function processContent(content) {
        if (typeof content !== 'string' || content.trim() === '') return '';
        if (/<[^>]+>/.test(content)) return content;
        return KD.escapeHtml(content).replace(/\r\n|\r|\n/g, '<br>');
    }

    function detectDevice() {
        const width = window.innerWidth || document.documentElement.clientWidth;
        if (width < 480) return 'mobile';
        if (width < 768) return 'tablet';
        return 'desktop';
    }

    function removeExistingModal() {
        [CONFIG.overlaySelector, CONFIG.modalSelector].forEach(function (id) {
            const existing = document.getElementById(id);
            if (existing && existing.parentNode) existing.parentNode.removeChild(existing);
        });
        document.removeEventListener('keydown', handleKeydown);
        currentElements = null;
    }

    function getFocusableElements(modal) {
        const selector = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
        const nodes = modal.querySelectorAll(selector);
        const focusable = [];
        for (let i = 0; i < nodes.length; i++) {
            if (!nodes[i].disabled && nodes[i].offsetParent !== null) {
                focusable.push(nodes[i]);
            }
        }
        return focusable;
    }

    function handleKeydown(event) {
        if (!isModalOpen || !currentElements) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
            return;
        }
        if (event.key === 'Tab') {
            const focusable = getFocusableElements(currentElements.modal);
            if (!focusable.length) {
                event.preventDefault();
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            const active = document.activeElement;
            const inside = focusable.indexOf(active) !== -1;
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
        const opts = options || {};
        removeExistingModal();

        const overlay = document.createElement('div');
        overlay.className = 'announcement-overlay';
        overlay.id = CONFIG.overlaySelector;

        const modal = document.createElement('div');
        modal.className = 'announcement-modal';
        modal.id = CONFIG.modalSelector;
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'announcementTitle');
        modal.tabIndex = -1;
        if (opts.type === 'important' || opts.type === 'success') {
            modal.classList.add(opts.type);
        }

        const header = document.createElement('div');
        header.className = 'announcement-header';

        const badge = document.createElement('span');
        badge.className = 'announcement-badge';
        badge.setAttribute('aria-hidden', 'true');
        badge.innerHTML = '<i class="fa fa-bullhorn"></i>';

        const heading = document.createElement('div');
        heading.className = 'announcement-heading';
        const titleEl = document.createElement('h3');
        titleEl.className = 'announcement-title';
        titleEl.id = 'announcementTitle';
        titleEl.textContent = title || '系统公告';
        heading.appendChild(titleEl);

        const closeBtn = document.createElement('button');
        closeBtn.className = 'announcement-close';
        closeBtn.type = 'button';
        closeBtn.setAttribute('aria-label', '关闭公告');
        closeBtn.innerHTML = '<i class="fa fa-times" aria-hidden="true"></i>';
        closeBtn.addEventListener('click', function () { closeModal(); });

        header.appendChild(badge);
        header.appendChild(heading);
        header.appendChild(closeBtn);

        const body = document.createElement('div');
        body.className = 'announcement-body';
        const contentEl = document.createElement('div');
        contentEl.className = 'announcement-content';
        contentEl.innerHTML = processContent(content || '');
        body.appendChild(contentEl);

        const footer = document.createElement('div');
        footer.className = 'announcement-footer';
        const dontShowLabel = document.createElement('label');
        dontShowLabel.className = 'announcement-dont-show';
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.id = 'announcementDontShow';
        checkbox.setAttribute('aria-label', CONFIG.cookieExpireHours + '小时内不再显示此公告');
        dontShowLabel.appendChild(checkbox);
        dontShowLabel.appendChild(document.createTextNode(CONFIG.cookieExpireHours + '小时内不再提示'));

        const confirmBtn = document.createElement('button');
        confirmBtn.className = 'announcement-btn';
        confirmBtn.type = 'button';
        confirmBtn.textContent = '我知道了';
        confirmBtn.addEventListener('click', function () { closeModal(); });

        footer.appendChild(dontShowLabel);
        footer.appendChild(confirmBtn);

        modal.appendChild(header);
        modal.appendChild(body);
        modal.appendChild(footer);
        overlay.appendChild(modal);
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) closeModal();
        });
        document.body.appendChild(overlay);
        currentElements = { overlay: overlay, modal: modal };
        return currentElements;
    }

    function showModal(title, content, options) {
        if (isModalOpen) return;
        const opts = options || {};
        if (!opts.forceShow && !shouldShowAnnouncement()) return;

        lastFocusedElement = document.activeElement;
        previousBodyOverflow = document.body.style.overflow;
        const elements = createModal(title, content, opts);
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
        if (typeof opts.onShow === 'function') opts.onShow();
    }

    function closeModal(callback) {
        if (!isModalOpen || !currentElements) {
            if (typeof callback === 'function') callback();
            return;
        }
        const elements = currentElements;
        const checkbox = elements.modal.querySelector('#announcementDontShow');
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
            if (!isModalOpen) document.body.style.overflow = previousBodyOverflow;
            if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
                lastFocusedElement.focus();
            }
            lastFocusedElement = null;
            if (typeof callback === 'function') callback();
        }, CONFIG.closeDuration);
    }

    function init(options) {
        const opts = options || {};
        if (opts.expireHours && typeof opts.expireHours === 'number') {
            CONFIG.cookieExpireHours = opts.expireHours;
        }
        if (opts.cookieName && typeof opts.cookieName === 'string') {
            CONFIG.cookieName = opts.cookieName;
        }
        if (opts.forceShow) setCookie(CONFIG.cookieName, '', -1);
        if (typeof opts.content !== 'string' || opts.content.trim() === '') return;

        function show() {
            showModal(opts.title, opts.content, {
                type: opts.type || 'normal',
                forceShow: opts.forceShow,
                onShow: opts.onShow,
                onClose: opts.onClose
            });
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', show);
        } else {
            setTimeout(show, 0);
        }
    }

    KD.announcementModal = {
        init: init,
        show: showModal,
        close: closeModal,
        reset: function () { setCookie(CONFIG.cookieName, '', -1); },
        getVersion: function () { return CONFIG.version; },
        isOpen: function () { return isModalOpen; },
        getDevice: detectDevice
    };
})(window, document);

(function () {
  'use strict';
  const configNode = document.getElementById('announcement-config');
  const modal = window.KD && window.KD.announcementModal;
  if (!configNode || !modal) return;
  try {
    const config = JSON.parse(configNode.textContent || '{}');
    modal.init({
      title: config.title || '系统公告',
      content: config.content || '',
      expireHours: config.expireHours || 1
    });
  } catch (error) {
    configNode.remove();
  }
})();
