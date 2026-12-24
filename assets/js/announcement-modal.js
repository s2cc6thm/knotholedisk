





(function(window, document) {
    'use strict';

    
    var CONFIG = {
        cookieName: 'announcement_closed',
        cookieExpireHours: 1,
        animationDuration: 400,
        overlaySelector: 'announcementOverlay',
        modalSelector: 'announcementModal',
        version: '2.0.0'
    };

    
    var currentElements = null;
    var isModalOpen = false;

    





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
        var ca = document.cookie.split(';');
        for (var i = 0; i < ca.length; i++) {
            var c = ca[i];
            while (c.charAt(0) === ' ') {
                c = c.substring(1);
            }
            if (c.indexOf(nameEQ) === 0) {
                return decodeURIComponent(c.substring(nameEQ.length));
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
        if (typeof str !== 'string') {
            return false;
        }
        
        var htmlTagPattern = /<[^>]+>/;
        return htmlTagPattern.test(str);
    }

    






    function processContent(content) {
        if (typeof content !== 'string' || content.trim() === '') {
            return '';
        }

        
        if (containsHtmlTags(content)) {
            
            return content;
        } else {
            
            
            return escapeHtml(content).replace(/\n/g, '<br>');
        }
    }

    



    function detectDevice() {
        var width = window.innerWidth || document.documentElement.clientWidth;
        if (width < 480) {
            return 'mobile';
        } else if (width < 768) {
            return 'tablet';
        }
        return 'desktop';
    }

    






    function createModal(title, content, options) {
        options = options || {};

        
        removeExistingModal();

        
        var overlay = document.createElement('div');
        overlay.className = 'announcement-overlay';
        overlay.id = CONFIG.overlaySelector;
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'announcementTitle');

        
        var modal = document.createElement('div');
        modal.className = 'announcement-modal';
        modal.id = CONFIG.modalSelector;

        
        if (options.type === 'important') {
            modal.classList.add('important');
        } else if (options.type === 'success') {
            modal.classList.add('success');
        }

        
        var header = document.createElement('div');
        header.className = 'announcement-header';

        var titleEl = document.createElement('h3');
        titleEl.className = 'announcement-title';
        titleEl.id = 'announcementTitle';
        titleEl.innerHTML = '<i class="fa fa-bullhorn" aria-hidden="true"></i> ' + escapeHtml(title || '系统公告');

        var closeBtn = document.createElement('button');
        closeBtn.className = 'announcement-close';
        closeBtn.innerHTML = '&times;';
        closeBtn.setAttribute('aria-label', '关闭公告');
        closeBtn.setAttribute('type', 'button');
        closeBtn.onclick = function() { closeModal(); };

        header.appendChild(titleEl);
        header.appendChild(closeBtn);

        
        var body = document.createElement('div');
        body.className = 'announcement-body';

        var icon = document.createElement('div');
        icon.className = 'announcement-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<i class="fa fa-info-circle"></i>';

        var contentEl = document.createElement('div');
        contentEl.className = 'announcement-content';
        
        var processedContent = processContent(content || '');
        contentEl.innerHTML = processedContent;

        body.appendChild(icon);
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
        confirmBtn.textContent = '我知道了';
        confirmBtn.setAttribute('type', 'button');
        confirmBtn.onclick = function() { closeModal(); };

        footer.appendChild(dontShowLabel);
        footer.appendChild(confirmBtn);

        
        modal.appendChild(header);
        modal.appendChild(body);
        modal.appendChild(footer);

        
        document.body.appendChild(overlay);
        document.body.appendChild(modal);

        
        overlay.onclick = function(e) {
            if (e.target === overlay) {
                closeModal();
            }
        };

        
        currentElements = { overlay: overlay, modal: modal };

        return currentElements;
    }

    


    function removeExistingModal() {
        var existingOverlay = document.getElementById(CONFIG.overlaySelector);
        var existingModal = document.getElementById(CONFIG.modalSelector);

        if (existingOverlay && existingOverlay.parentNode) {
            existingOverlay.parentNode.removeChild(existingOverlay);
        }
        if (existingModal && existingModal.parentNode) {
            existingModal.parentNode.removeChild(existingModal);
        }

        
        document.removeEventListener('keydown', handleEscKey);
        window.removeEventListener('resize', handleResize);
    }

    



    function handleEscKey(e) {
        if (e.key === 'Escape' && isModalOpen) {
            closeModal();
        }
    }

    


    function handleResize() {
        
        if (isModalOpen && currentElements && currentElements.modal) {
            
            var rect = currentElements.modal.getBoundingClientRect();
            var viewportHeight = window.innerHeight;

            if (rect.height > viewportHeight * 0.9) {
                currentElements.modal.style.maxHeight = (viewportHeight * 0.88) + 'px';
            }
        }
    }

    





    function showModal(title, content, options) {
        if (isModalOpen) {
            return;
        }

        options = options || {};

        
        if (!options.forceShow && !shouldShowAnnouncement()) {
            return;
        }

        var elements = createModal(title, content, options);

        
        void elements.modal.offsetWidth;

        
        elements.overlay.classList.add('active', 'animating-in');
        elements.modal.classList.add('active', 'animating-in');

        isModalOpen = true;

        
        setTimeout(function() {
            elements.modal.classList.remove('animating-in');
            elements.overlay.classList.remove('animating-in');
        }, CONFIG.animationDuration);

        
        document.body.style.overflow = 'hidden';

        
        document.addEventListener('keydown', handleEscKey);

        
        window.addEventListener('resize', handleResize);

        
        if (typeof options.onShow === 'function') {
            options.onShow();
        }

        
        setTimeout(function() {
            var confirmBtn = elements.modal.querySelector('.announcement-btn');
            if (confirmBtn) {
                confirmBtn.focus();
            }
        }, 100);
    }

    



    function closeModal(callback) {
        if (!isModalOpen || !currentElements) {
            if (typeof callback === 'function') {
                callback();
            }
            return;
        }

        var overlay = currentElements.overlay;
        var modal = currentElements.modal;
        var checkbox = document.getElementById('announcementDontShow');

        if (!overlay || !modal) {
            isModalOpen = false;
            if (typeof callback === 'function') {
                callback();
            }
            return;
        }

        
        if (checkbox && checkbox.checked) {
            setCookie(CONFIG.cookieName, 'true', CONFIG.cookieExpireHours);
        }

        
        modal.classList.add('animating-out');
        overlay.classList.add('animating-out');
        overlay.classList.remove('active');

        isModalOpen = false;

        
        setTimeout(function() {
            removeExistingModal();
            document.body.style.overflow = '';

            
            if (typeof callback === 'function') {
                callback();
            }
        }, 250);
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

        
        if (!options.content || options.content.trim() === '') {
            console.warn('AnnouncementModal: 公告内容为空，不显示弹窗');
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
        console.log('AnnouncementModal: 公告状态已重置');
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

    
    document.addEventListener('DOMContentLoaded', function() {
        
        console.log('AnnouncementModal v' + CONFIG.version + ' 已加载');
    });

})(window, document);
