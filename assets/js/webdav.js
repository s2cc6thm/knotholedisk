(function (window, document) {
    'use strict';
    let toastTimer = null;
    const toastEl = document.getElementById('webdavToast');
    function showToast(message, isError) {
        if (!toastEl) {
            return;
        }
        toastEl.textContent = message;
        toastEl.classList.toggle('is-error', Boolean(isError));
        toastEl.classList.add('is-visible');
        if (toastTimer) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(function () {
            toastEl.classList.remove('is-visible');
        }, 2000);
    }
    function fallbackCopy(text) {
        const textarea = document.createElement('textarea');
        const active = document.activeElement;
        let succeeded = false;
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.top = '-9999px';
        textarea.style.left = '-9999px';
        textarea.style.opacity = '0';
        textarea.style.fontSize = '16px';
        document.body.appendChild(textarea);
        try {
            textarea.focus();
            textarea.select();
            textarea.setSelectionRange(0, text.length);
            succeeded = document.execCommand('copy');
        } catch (err) {
            succeeded = false;
        } finally {
            document.body.removeChild(textarea);
            if (active && typeof active.focus === 'function') {
                try {
                    active.focus();
                } catch (focusErr) {}
            }
        }
        return succeeded;
    }
    function clipboardWriteWithTimeout(text) {
        if (!(navigator.clipboard && window.isSecureContext && typeof navigator.clipboard.writeText === 'function')) {
            return Promise.resolve(false);
        }
        return new Promise(function (resolve) {
            let settled = false;
            const timer = window.setTimeout(function () {
                if (!settled) {
                    settled = true;
                    resolve(false);
                }
            }, 400);
            try {
                navigator.clipboard.writeText(text).then(function () {
                    if (!settled) {
                        settled = true;
                        window.clearTimeout(timer);
                        resolve(true);
                    }
                }, function () {
                    if (!settled) {
                        settled = true;
                        window.clearTimeout(timer);
                        resolve(false);
                    }
                });
            } catch (err) {
                if (!settled) {
                    settled = true;
                    window.clearTimeout(timer);
                    resolve(false);
                }
            }
        });
    }
    function copyText(text) {
        if (window.location && window.location.protocol === 'https:') {
            return clipboardWriteWithTimeout(text).then(function (ok) {
                return ok ? true : fallbackCopy(text);
            });
        }
        if (fallbackCopy(text)) {
            return Promise.resolve(true);
        }
        return clipboardWriteWithTimeout(text);
    }
    function setButtonState(btn, ok, label) {
        const icon = btn.querySelector('i');
        const textSpan = btn.querySelector('span');
        if (!btn.dataset.origLabel && textSpan) {
            btn.dataset.origLabel = textSpan.textContent;
        }
        if (!btn.dataset.origIcon && icon) {
            btn.dataset.origIcon = icon.className;
        }
        if (btn._copyTimer) {
            window.clearTimeout(btn._copyTimer);
        }
        btn.classList.remove('is-copied', 'is-error');
        if (ok) {
            btn.classList.add('is-copied');
            if (icon) {
                icon.className = 'fa fa-check';
            }
            if (textSpan) {
                textSpan.textContent = '已复制';
            }
            showToast((label ? label : '内容') + '已复制', false);
        } else {
            btn.classList.add('is-error');
            if (icon) {
                icon.className = 'fa fa-exclamation-circle';
            }
            if (textSpan) {
                textSpan.textContent = '请手动复制';
            }
            showToast('自动复制失败，请手动选中文本复制', true);
        }
        btn._copyTimer = window.setTimeout(function () {
            btn.classList.remove('is-copied', 'is-error');
            if (icon && btn.dataset.origIcon) {
                icon.className = btn.dataset.origIcon;
            }
            if (textSpan && btn.dataset.origLabel) {
                textSpan.textContent = btn.dataset.origLabel;
            }
        }, 1800);
    }
    document.addEventListener('click', function (event) {
        const btn = event.target.closest ? event.target.closest('.webdav-copy-btn') : null;
        if (!btn) {
            return;
        }
        event.preventDefault();
        const value = btn.getAttribute('data-copy-value');
        if (value === null) {
            return;
        }
        const label = btn.getAttribute('data-copy-label') || '';
        try {
            copyText(value).then(function (ok) {
                setButtonState(btn, Boolean(ok), label);
            }, function () {
                setButtonState(btn, false, label);
            });
        } catch (err) {
            setButtonState(btn, false, label);
        }
    });
})(window, document);
