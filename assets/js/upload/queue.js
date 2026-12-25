(function (window) {
    'use strict';

    const KD = window.KD = window.KD || {};

    const FILE_TYPES = {
        image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico', 'avif'],
        video: ['mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'm4v', 'ts'],
        audio: ['mp3', 'wav', 'flac', 'aac', 'ogg', 'm4a', 'wma'],
        archive: ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz', 'iso'],
        doc: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'md', 'csv', 'epub']
    };

    const STATUS_TEXT = {
        pending: '等待中',
        hashing: '计算校验',
        uploading: '上传中',
        completed: '已完成',
        error: '上传失败'
    };

    function formatSize(size) {
        const bytes = Number(size) || 0;
        if (bytes < 1024) {
            return bytes + ' B';
        }
        if (bytes < 1024 * 1024) {
            return (bytes / 1024).toFixed(2) + ' KB';
        }
        if (bytes < 1024 * 1024 * 1024) {
            return (bytes / 1024 / 1024).toFixed(2) + ' MB';
        }
        return (bytes / 1024 / 1024 / 1024).toFixed(2) + ' GB';
    }

    function getFileIcon(name) {
        const ext = (String(name).split('.').pop() || '').toLowerCase();
        if (FILE_TYPES.image.indexOf(ext) > -1) {
            return { icon: 'fa-file-image-o', tone: 'image' };
        }
        if (FILE_TYPES.video.indexOf(ext) > -1) {
            return { icon: 'fa-file-video-o', tone: 'video' };
        }
        if (FILE_TYPES.audio.indexOf(ext) > -1) {
            return { icon: 'fa-file-audio-o', tone: 'audio' };
        }
        if (FILE_TYPES.archive.indexOf(ext) > -1) {
            return { icon: 'fa-file-archive-o', tone: 'archive' };
        }
        if (FILE_TYPES.doc.indexOf(ext) > -1) {
            return { icon: 'fa-file-text-o', tone: 'doc' };
        }
        return { icon: 'fa-file-o', tone: '' };
    }

    function getStatusText(status) {
        return STATUS_TEXT[status] || status;
    }

    function buildSummary(queue) {
        if (queue.length === 0) {
            return '';
        }
        let totalSize = 0;
        const folders = {};
        queue.forEach(function (item) {
            totalSize += Number(item.file.size) || 0;
            const path = item.relativePath || item.file.name;
            const slash = path.indexOf('/');
            if (slash > 0) {
                folders[path.substring(0, slash)] = true;
            }
        });
        const folderCount = Object.keys(folders).length;
        const folderSuffix = folderCount > 0 ? '（来自 ' + folderCount + ' 个文件夹）' : '';
        return '共 ' + queue.length + ' 个文件' + folderSuffix + ' · ' + formatSize(totalSize);
    }

    function createEmptyItem() {
        const item = KD.createEl('li', 'queue-empty');
        item.appendChild(KD.createEl('i', 'fa fa-inbox'));
        item.appendChild(KD.createEl('strong', '', '暂无上传任务'));
        item.appendChild(KD.createEl('span', '', '拖入文件或文件夹，或点击上方区域开始'));
        return item;
    }

    function createItem(item, statusText) {
        const displayName = item.relativePath || item.file.name;
        const type = getFileIcon(displayName);
        const status = String(item.status || '');
        const listItem = KD.createEl('li', 'queue-item');
        listItem.setAttribute('data-status', status);

        const iconWrap = KD.createEl('span', 'queue-file-icon' + (type.tone ? ' tone-' + type.tone : ''));
        iconWrap.appendChild(KD.createEl('i', 'fa ' + type.icon));
        listItem.appendChild(iconWrap);

        const main = KD.createEl('div', 'queue-main');
        const nameRow = KD.createEl('div', 'queue-name-row');
        const nameEl = KD.createEl('span', 'queue-name', displayName);
        nameEl.title = displayName;
        nameRow.appendChild(nameEl);
        nameRow.appendChild(KD.createEl('span', 'queue-size', formatSize(item.file.size)));
        main.appendChild(nameRow);

        const progress = KD.createEl('div', 'queue-progress');
        const progressBar = KD.createEl('span', 'queue-progress-bar');
        const percent = Math.max(0, Math.min(100, Number(item.progress) || 0));
        progressBar.style.width = percent + '%';
        progress.appendChild(progressBar);
        main.appendChild(progress);

        const meta = KD.createEl('div', 'queue-meta');
        meta.appendChild(KD.createEl('span', 'queue-status is-' + status, statusText));
        if (status === 'uploading' && item.speed && item.speed !== '0 B/s') {
            meta.appendChild(KD.createEl('span', 'queue-speed', String(item.speed)));
        }
        if (status === 'error' && item.message) {
            meta.appendChild(KD.createEl('span', 'queue-error', String(item.message)));
        }
        main.appendChild(meta);
        listItem.appendChild(main);

        const removeButton = KD.createEl('button', 'queue-remove');
        removeButton.type = 'button';
        removeButton.setAttribute('data-remove-id', item.id);
        removeButton.title = '移除';
        removeButton.setAttribute('aria-label', '移除文件');
        removeButton.appendChild(KD.createEl('i', 'fa fa-times'));
        listItem.appendChild(removeButton);
        return listItem;
    }

    KD.uploadQueue = {
        FILE_TYPES: FILE_TYPES,
        STATUS_TEXT: STATUS_TEXT,
        formatSize: formatSize,
        getFileIcon: getFileIcon,
        getStatusText: getStatusText,
        buildSummary: buildSummary,
        createEmptyItem: createEmptyItem,
        createItem: createItem
    };
})(window);
