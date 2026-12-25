(function (window, document) {
    'use strict';

    let previewVisible = false;

    function showToast(message) {
        const toast = document.getElementById('toast');
        const toastMsg = document.getElementById('toastMsg');
        if (!toast || !toastMsg) return;
        toastMsg.textContent = message;
        toast.classList.add('show');
        window.setTimeout(function () {
            toast.classList.remove('show');
        }, 2500);
    }

    function fallbackCopy(input) {
        input.select();
        input.setSelectionRange(0, 99999);
        try {
            document.execCommand('copy');
            showToast('链接已复制到剪贴板');
        } catch (error) {
            showToast('复制失败，请手动复制');
        }
        if (window.getSelection) {
            window.getSelection().removeAllRanges();
        }
    }

    window.togglePreview = function () {
        const previewPanel = document.getElementById('previewPanel');
        const content = document.querySelector('.file-view-content');
        const previewBtn = document.getElementById('previewBtn');
        if (!previewPanel) return;
        previewVisible = !previewVisible;
        previewPanel.hidden = !previewVisible;
        if (content) content.classList.toggle('has-preview', previewVisible);
        if (previewBtn) {
            previewBtn.innerHTML = previewVisible
                ? '<i class="fa fa-eye-slash"></i> 关闭预览'
                : '<i class="fa fa-eye"></i> 在线预览';
            previewBtn.classList.toggle('btn-primary', !previewVisible);
            previewBtn.classList.toggle('btn-secondary', previewVisible);
        }
    };

    window.copyLink = function (inputId) {
        const input = document.getElementById(inputId);
        if (!input) return;
        const value = input.value;
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(value).then(function () {
                showToast('链接已复制到剪贴板');
            }).catch(function () {
                fallbackCopy(input);
            });
            return;
        }
        fallbackCopy(input);
    };

    function bindActions() {
        const previewBtn = document.getElementById('previewBtn');
        if (previewBtn) {
            previewBtn.addEventListener('click', function () {
                window.togglePreview();
            });
        }
        document.querySelectorAll('.btn-close-preview').forEach(function (button) {
            button.addEventListener('click', function () {
                window.togglePreview();
            });
        });
        document.querySelectorAll('.btn-copy-link').forEach(function (button) {
            button.addEventListener('click', function () {
                window.copyLink(button.getAttribute('data-target') || '');
            });
        });
        const closeButton = document.getElementById('closeFileView');
        if (closeButton) {
            closeButton.addEventListener('click', function () {
                window.close();
            });
        }
        document.querySelectorAll('.link-input-group input').forEach(function (input) {
            input.addEventListener('click', function () {
                this.select();
            });
        });
        const previewPanel = document.getElementById('previewPanel');
        const content = document.querySelector('.file-view-content');
        if (previewPanel && content && !previewPanel.hidden) {
            content.classList.add('has-preview');
            previewVisible = true;
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindActions);
    } else {
        bindActions();
    }
})(window, document);
