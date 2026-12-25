(function (window, document, $) {
    'use strict';

    window.KD = window.KD || {};

    const FILE_TONE_GROUPS = {
        image: ['png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp', 'ico', 'svg', 'svgz', 'tif', 'tiff', 'heic', 'avif', 'psd'],
        video: ['mp4', 'webm', 'flv', 'mov', '3gp', 'avi', 'mpg', 'mpeg', 'wmv', 'mkv', 'ts', 'm4v', 'rmvb', 'ogv'],
        audio: ['mp3', 'wav', 'wma', 'ogg', 'm4a', 'flac', 'ape', 'aac', 'mid', 'aif', 'au'],
        pdf: ['pdf'],
        word: ['doc', 'docx', 'rtf', 'wps', 'odt', 'xps'],
        excel: ['xls', 'xlsx', 'ods', 'csv'],
        ppt: ['ppt', 'pptx', 'pptm', 'odp'],
        archive: ['zip', '7z', 'rar', 'tgz', 'gz', 'xz', 'tar', 'jar', 'iso', 'cab', 'bz2'],
        code: ['php', 'py', 'js', 'css', 'html', 'htm', 'json', 'xml', 'sql', 'java', 'go', 'c', 'cpp', 'h', 'sh', 'bat', 'rb', 'ts', 'vue', 'yml', 'yaml'],
        text: ['txt', 'log', 'md', 'ini', 'conf', 'config']
    };

    const FILE_TONE_ICONS = {
        image: 'fa-file-image-o',
        video: 'fa-file-video-o',
        audio: 'fa-file-audio-o',
        pdf: 'fa-file-pdf-o',
        word: 'fa-file-word-o',
        excel: 'fa-file-excel-o',
        ppt: 'fa-file-powerpoint-o',
        archive: 'fa-file-archive-o',
        code: 'fa-file-code-o',
        text: 'fa-file-text-o',
        file: 'fa-file-o'
    };

    const PREVIEW_IMAGE_EXTS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg', 'avif', 'heic', 'ico'];

    const state = {
        currentFolderId: 0,
        currentRightClickItem: null,
        fsCurrentFolderId: 0,
        fsCurrentParentId: 0,
        fsSelectedFolderId: null
    };

    window.currentFolderId = 0;
    window.fsCurrentParentId = 0;

    function setCurrentFolderId(id) {
        state.currentFolderId = id;
        window.currentFolderId = id;
    }

    function setSelectorParentId(id) {
        state.fsCurrentParentId = id;
        window.fsCurrentParentId = id;
    }

    function getCsrfToken() {
        return $('#csrf_token').val() || $('input[name="csrf_token"]').val() || '';
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function escapeJsStr(text) {
        return String(text == null ? '' : text)
            .replace(/\\/g, '\\\\')
            .replace(/'/g, "\\'")
            .replace(/\r/g, '\\r')
            .replace(/\n/g, '\\n');
    }

    function formatSize(size) {
        if (size < 1024) return size + ' B';
        if (size < 1024 * 1024) return (size / 1024).toFixed(2) + ' KB';
        if (size < 1024 * 1024 * 1024) return (size / 1024 / 1024).toFixed(2) + ' MB';
        return (size / 1024 / 1024 / 1024).toFixed(2) + ' GB';
    }

    function copyDriveText(text, done) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(function () {
                layer.prompt({ title: '复制分享链接', value: text, formType: 0 });
            });
            return;
        }
        layer.prompt({ title: '复制分享链接', value: text, formType: 0 });
    }

    function driveFileTone(file) {
        const type = String(file.type || '').toLowerCase();
        const name = String(file.name || '');
        const match = name.match(/\.([a-z0-9]+)$/i);
        const ext = (match ? match[1] : type).toLowerCase();
        let tone = 'file';
        if (type.indexOf('image/') === 0) {
            tone = 'image';
        } else if (type.indexOf('video/') === 0) {
            tone = 'video';
        } else if (type.indexOf('audio/') === 0) {
            tone = 'audio';
        } else {
            const keys = Object.keys(FILE_TONE_GROUPS);
            for (let i = 0; i < keys.length; i++) {
                if (FILE_TONE_GROUPS[keys[i]].indexOf(ext) !== -1) {
                    tone = keys[i];
                    break;
                }
            }
        }
        return { tone: tone, icon: FILE_TONE_ICONS[tone] || 'fa-file-o' };
    }

    function driveFileVisual(file) {
        const meta = driveFileTone(file);
        const type = String(file.type || '').toLowerCase();
        const name = String(file.name || '');
        const match = name.match(/\.([a-z0-9]+)$/i);
        const ext = (match ? match[1] : type).toLowerCase();
        if (type.indexOf('image/') === 0 || PREVIEW_IMAGE_EXTS.indexOf(ext) !== -1) {
            return '<div class="file-icon is-image image-preview"><img src="../thumb.php?id=' + encodeURIComponent(file.id) + '" alt="" loading="lazy"></div>';
        }
        return '<div class="file-icon is-' + meta.tone + '"><i class="fa ' + meta.icon + '"></i></div>';
    }

    window.KD.disk = {
        state: state,
        setCurrentFolderId: setCurrentFolderId,
        setSelectorParentId: setSelectorParentId,
        getCsrfToken: getCsrfToken,
        escapeHtml: escapeHtml,
        escapeJsStr: escapeJsStr,
        formatSize: formatSize,
        copyDriveText: copyDriveText,
        driveFileTone: driveFileTone,
        driveFileVisual: driveFileVisual
    };

    window.escapeHtml = escapeHtml;
    window.formatSize = formatSize;
})(window, document, window.jQuery);
