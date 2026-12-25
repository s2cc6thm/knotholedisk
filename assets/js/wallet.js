(function (window, document) {
    'use strict';
    const input = document.getElementById('walletQrInput');
    const preview = document.getElementById('walletQrPreview');
    const previewImage = document.getElementById('walletQrPreviewImage');
    const fileName = document.getElementById('walletQrFileName');
    const note = document.getElementById('walletQrNote');
    const status = document.getElementById('walletQrStatus');
    const error = document.getElementById('walletQrError');
    if (!input || !preview || !previewImage || !fileName || !error) return;
    const form = input.form;
    const submitButton = form ? form.querySelector('button[type="submit"], .wallet-button') : null;
    const allowedTypes = ['image/png', 'image/jpeg', 'image/webp'];
    const allowedExts = ['png', 'jpg', 'jpeg', 'webp'];
    const maxSize = 2 * 1024 * 1024;
    const maxSide = 1600;
    let objectUrl = null;
    let busy = false;
    let requestId = 0;
    function setError(message) {
        error.textContent = message || '';
        error.hidden = !message;
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
    }
    function setStatus(message) {
        if (!status) return;
        status.textContent = message || '';
        status.hidden = !message;
    }
    function setBusy(value) {
        busy = value;
        if (submitButton) submitButton.disabled = value;
    }
    function formatSize(bytes) {
        if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }
    function replaceExtension(name) {
        const base = String(name || 'qrcode').replace(/\.[^.]+$/, '');
        return (base || 'qrcode') + '.jpg';
    }
    function clearPreview() {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        previewImage.removeAttribute('src');
        fileName.textContent = '';
        preview.hidden = true;
        if (note) note.textContent = '点击上方可重新选择';
    }
    function showPreview(file) {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(file);
        previewImage.src = objectUrl;
        fileName.textContent = file.name;
        if (note) note.textContent = '点击上方可重新选择';
        preview.hidden = false;
    }
    function assignFile(file) {
        if (typeof DataTransfer === 'undefined') return false;
        try {
            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            return input.files && input.files.length === 1;
        } catch (e) {
            return false;
        }
    }
    function loadImage(file) {
        return new Promise(function (resolve, reject) {
            const url = URL.createObjectURL(file);
            const image = new Image();
            image.onload = function () {
                URL.revokeObjectURL(url);
                resolve(image);
            };
            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('无法识别为有效图片，请重新选择'));
            };
            image.src = url;
        });
    }
    function canvasToBlob(canvas, type, quality) {
        return new Promise(function (resolve) {
            if (!canvas.toBlob) {
                resolve(null);
                return;
            }
            canvas.toBlob(function (blob) {
                resolve(blob);
            }, type, quality);
        });
    }
    function compressImage(file) {
        return loadImage(file).then(function (image) {
            const width = image.naturalWidth || image.width;
            const height = image.naturalHeight || image.height;
            if (!width || !height) throw new Error('无法识别为有效图片，请重新选择');
            const baseScale = Math.min(1, maxSide / Math.max(width, height));
            const scales = [1, 0.82, 0.66, 0.5];
            const qualities = [0.92, 0.82, 0.7, 0.58, 0.46];
            let scaleIndex = 0;
            let qualityIndex = 0;
            function attempt() {
                const scale = baseScale * scales[scaleIndex];
                const quality = qualities[qualityIndex];
                const targetWidth = Math.max(1, Math.round(width * scale));
                const targetHeight = Math.max(1, Math.round(height * scale));
                const canvas = document.createElement('canvas');
                canvas.width = targetWidth;
                canvas.height = targetHeight;
                const context = canvas.getContext('2d');
                if (!context) return Promise.reject(new Error('当前浏览器不支持图片压缩，请选择小于 2MB 的图片'));
                context.fillStyle = '#ffffff';
                context.fillRect(0, 0, targetWidth, targetHeight);
                context.drawImage(image, 0, 0, targetWidth, targetHeight);
                return canvasToBlob(canvas, 'image/jpeg', quality).then(function (blob) {
                    if (!blob) throw new Error('当前浏览器不支持图片压缩，请选择小于 2MB 的图片');
                    if (blob.size <= maxSize) {
                        return new File([blob], replaceExtension(file.name), {
                            type: 'image/jpeg',
                            lastModified: Date.now()
                        });
                    }
                    qualityIndex++;
                    if (qualityIndex >= qualities.length) {
                        qualityIndex = 0;
                        scaleIndex++;
                    }
                    if (scaleIndex >= scales.length) {
                        throw new Error('图片压缩后仍超过 2MB，请裁剪后重试');
                    }
                    return attempt();
                });
            }
            return attempt();
        });
    }
    input.addEventListener('change', function () {
        const file = input.files && input.files[0];
        const currentId = ++requestId;
        setBusy(false);
        setError('');
        setStatus('');
        if (!file) {
            clearPreview();
            return;
        }
        const mime = String(file.type || '').toLowerCase();
        const extension = String(file.name || '').split('.').pop().toLowerCase();
        if (mime ? allowedTypes.indexOf(mime) === -1 : allowedExts.indexOf(extension) === -1) {
            input.value = '';
            clearPreview();
            setError('二维码仅支持 PNG、JPG、WEBP 格式');
            return;
        }
        if (file.size <= maxSize) {
            clearPreview();
            showPreview(file);
            return;
        }
        setBusy(true);
        setStatus('图片超过 2MB，正在自动压缩...');
        compressImage(file).then(function (compressed) {
            if (currentId !== requestId) return;
            if (!assignFile(compressed)) {
                input.value = '';
                clearPreview();
                setStatus('');
                setError('当前浏览器不支持自动压缩，请选择小于 2MB 的图片');
                return;
            }
            clearPreview();
            showPreview(compressed);
            setStatus('已自动压缩至 ' + formatSize(compressed.size));
        }).catch(function (err) {
            if (currentId !== requestId) return;
            input.value = '';
            clearPreview();
            setStatus('');
            setError((err && err.message) || '图片自动压缩失败，请选择小于 2MB 的图片');
        }).then(function () {
            if (currentId === requestId) setBusy(false);
        });
    });
    if (form) {
        form.addEventListener('submit', function (event) {
            if (busy) {
                event.preventDefault();
                setError('图片正在压缩，请稍候再提交');
            }
        });
    }
    window.addEventListener('pagehide', function () {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
    });
})(window, document);
