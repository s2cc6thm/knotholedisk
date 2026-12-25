(function (window, document) {
    'use strict';

    const MU = window.MessageUtils = window.MessageUtils || {};

    function bindAvatarFallbackImages(scope) {
        const root = scope || document;
        const images = root.querySelectorAll('img[data-avatar-fallback]');
        Array.prototype.forEach.call(images, function (img) {
            if (img.getAttribute('data-avatar-bound') === '1') {
                return;
            }
            img.setAttribute('data-avatar-bound', '1');
            img.addEventListener('error', function onError() {
                const fallback = img.getAttribute('data-avatar-fallback');
                if (fallback && img.getAttribute('src') !== fallback) {
                    img.setAttribute('src', fallback);
                    return;
                }
                img.removeEventListener('error', onError);
                img.remove();
            });
            if (img.complete && img.naturalWidth === 0) {
                img.dispatchEvent(new Event('error'));
            }
        });
    }

    function setText(el, text) {
        if (el) {
            el.textContent = text;
        }
    }

    function setDisabled(el, disabled) {
        if (el) {
            el.disabled = !!disabled;
        }
    }

    function setHidden(el, hidden) {
        if (el) {
            el.hidden = !!hidden;
        }
    }

    function setDisplay(el, display) {
        if (el) {
            el.style.display = display;
        }
    }

    function setValue(el, value) {
        if (el) {
            el.value = value;
        }
    }

    MU.utils = {
        bindAvatarFallbackImages: bindAvatarFallbackImages,
        setText: setText,
        setDisabled: setDisabled,
        setHidden: setHidden,
        setDisplay: setDisplay,
        setValue: setValue
    };
})(window, document);
