(function (window, document) {
    'use strict';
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
        if (size < 1024) return size + ' B';
        if (size < 1024 * 1024) return (size / 1024).toFixed(2) + ' KB';
        if (size < 1024 * 1024 * 1024) return (size / 1024 / 1024).toFixed(2) + ' MB';
        return (size / 1024 / 1024 / 1024).toFixed(2) + ' GB';
    }
    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }
    function getFileIcon(name) {
        const ext = (String(name).split('.').pop() || '').toLowerCase();
        if (FILE_TYPES.image.indexOf(ext) > -1) return { icon: 'fa-file-image-o', tone: 'image' };
        if (FILE_TYPES.video.indexOf(ext) > -1) return { icon: 'fa-file-video-o', tone: 'video' };
        if (FILE_TYPES.audio.indexOf(ext) > -1) return { icon: 'fa-file-audio-o', tone: 'audio' };
        if (FILE_TYPES.archive.indexOf(ext) > -1) return { icon: 'fa-file-archive-o', tone: 'archive' };
        if (FILE_TYPES.doc.indexOf(ext) > -1) return { icon: 'fa-file-text-o', tone: 'doc' };
        return { icon: 'fa-file-o', tone: '' };
    }
    function filesFromFileList(fileList) {
        const out = [];
        if (!fileList) return out;
        for (let i = 0; i < fileList.length; i++) {
            out.push({ file: fileList[i], path: fileList[i].webkitRelativePath || fileList[i].name });
        }
        return out;
    }
    function collectEntryFiles(entry, parentPath, collected) {
        if (!entry) return Promise.resolve();
        const path = parentPath ? parentPath + '/' + entry.name : entry.name;
        if (entry.isFile) {
            return new Promise(function (resolve) {
                entry.file(function (file) {
                    collected.push({ file: file, path: path });
                    resolve();
                }, resolve);
            });
        }
        if (entry.isDirectory) {
            const reader = entry.createReader();
            return new Promise(function (resolve) {
                const readBatch = function () {
                    reader.readEntries(function (entries) {
                        if (!entries.length) { resolve(); return; }
                        Promise.all(entries.map(function (child) {
                            return collectEntryFiles(child, path, collected);
                        })).then(readBatch).catch(readBatch);
                    }, resolve);
                };
                readBatch();
            });
        }
        return Promise.resolve();
    }
    function collectDroppedFiles(dataTransfer) {
        return new Promise(function (resolve) {
            const items = dataTransfer && dataTransfer.items;
            const entries = [];
            if (items && items.length && typeof items[0].webkitGetAsEntry === 'function') {
                for (let i = 0; i < items.length; i++) {
                    if (items[i].kind !== 'file') continue;
                    const entry = items[i].webkitGetAsEntry();
                    if (entry) entries.push(entry);
                }
            }
            if (entries.length) {
                const collected = [];
                Promise.all(entries.map(function (entry) {
                    return collectEntryFiles(entry, '', collected);
                })).then(function () { resolve(collected); }).catch(function () {
                    resolve(filesFromFileList(dataTransfer.files));
                });
                return;
            }
            resolve(filesFromFileList(dataTransfer.files));
        });
    }
    function bindClickIds(ids, handler) {
        ids.forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.addEventListener('click', handler);
        });
    }
    function buildQueueSummary(queue) {
        if (queue.length === 0) return '';
        let totalSize = 0;
        const folders = {};
        for (let i = 0; i < queue.length; i++) {
            totalSize += queue[i].file.size;
            const path = queue[i].relativePath || queue[i].file.name;
            const slash = path.indexOf('/');
            if (slash > 0) folders[path.substring(0, slash)] = true;
        }
        const folderCount = Object.keys(folders).length;
        const base = '共 ' + queue.length + ' 个文件' + (folderCount > 0 ? '（来自 ' + folderCount + ' 个文件夹）' : '');
        return base + ' · ' + formatSize(totalSize);
    }
    const uploadPage = {
        uploader: null,
        fileTypes: FILE_TYPES,
        formatSize: formatSize,
        escapeHtml: escapeHtml,
        getFileIcon: getFileIcon,
        getStatusText: function (status) { return STATUS_TEXT[status] || status; },
        init: function () {
            const folderSel = document.getElementById('folder_id');
            if (folderSel) {
                window.currentFolderId = parseInt(folderSel.value || '0', 10) || 0;
                folderSel.addEventListener('change', function () {
                    window.currentFolderId = parseInt(this.value || '0', 10) || 0;
                });
            }
            this.initUploader();
            this.bindDropZone();
            this.bindControls();
            this.renderQueue(this.uploader.queue);
        },
        bindDropZone: function () {
            const self = this;
            const dropZone = document.getElementById('drop-zone');
            const fileInput = document.getElementById('file-input');
            const folderInput = document.getElementById('folder-input');
            if (!dropZone || !fileInput) return;
            dropZone.addEventListener('click', function (e) {
                if (e.target && e.target.closest && e.target.closest('button, input')) return;
                fileInput.click();
            });
            bindClickIds(['btn-pick-files'], function (e) { e.stopPropagation(); fileInput.click(); });
            if (folderInput) {
                bindClickIds(['btn-pick-folder'], function (e) { e.stopPropagation(); folderInput.click(); });
                folderInput.addEventListener('change', function () {
                    if (self.uploader && this.files && this.files.length > 0) {
                        self.addCollectedFiles(filesFromFileList(this.files));
                    }
                    this.value = '';
                });
            }
            fileInput.addEventListener('change', function () {
                if (self.uploader && this.files && this.files.length > 0) self.uploader.addFiles(this.files);
                this.value = '';
            });
            ['dragenter', 'dragover', 'drop'].forEach(function (evtName) {
                document.addEventListener(evtName, function (e) { e.preventDefault(); e.stopPropagation(); });
            });
            document.addEventListener('dragover', function (e) {
                const types = (e.dataTransfer && e.dataTransfer.types) || [];
                if (types.indexOf('Files') > -1) dropZone.classList.add('drag-over');
            });
            document.addEventListener('dragleave', function (e) {
                if (!e.relatedTarget) dropZone.classList.remove('drag-over');
            });
            document.addEventListener('drop', function (e) {
                dropZone.classList.remove('drag-over');
                if (!e.dataTransfer || !self.uploader) return;
                collectDroppedFiles(e.dataTransfer).then(function (collected) { self.addCollectedFiles(collected); });
            });
        },
        bindControls: function () {
            const self = this;
            const showHomeChk = document.getElementById('show-home-chk');
            if (showHomeChk && self.uploader) {
                self.uploader.setShowInHome(showHomeChk.checked);
                showHomeChk.addEventListener('change', function () { self.uploader.setShowInHome(this.checked); });
            }
            bindClickIds(['btn-start', 'btn-start-bottom'], function () {
                if (!self.uploader) return;
                self.uploader.start();
                self.renderQueue(self.uploader.queue);
            });
            bindClickIds(['btn-clear', 'btn-clear-bottom'], function () { self.clearCompleted(); });
            document.addEventListener('paste', function (e) {
                const items = ((e.clipboardData || window.clipboardData).items) || [];
                for (let i = 0; i < items.length; i++) {
                    if (items[i].type.indexOf('text/') === -1) {
                        const file = items[i].getAsFile();
                        if (file && self.uploader) self.uploader.addFiles([file]);
                        break;
                    }
                }
            });
        },
        addCollectedFiles: function (collected) {
            if (!this.uploader || !collected || !collected.length) return;
            this.uploader.addFiles(
                collected.map(function (item) { return item.file; }),
                collected.map(function (item) { return item.path; })
            );
        },
        initUploader: function () {
            const self = this;
            if (self.uploader) return;
            const refresh = function () { self.renderQueue(self.uploader.queue); };
            self.uploader = new window.BatchUploader({
                onQueueUpdate: function (queue) { self.renderQueue(queue); },
                onProgress: refresh,
                onSuccess: refresh,
                onError: refresh,
                onComplete: function () {
                    refresh();
                    const failed = self.uploader.queue.filter(function (item) { return item.status === 'error'; }).length;
                    if (failed > 0) {
                        if (typeof window.layer !== 'undefined') window.layer.msg(failed + ' 个文件上传失败，请查看队列中的错误信息', { icon: 2 });
                        return;
                    }
                    if (typeof window.layer !== 'undefined') window.layer.msg('全部文件上传完成', { icon: 1 });
                    setTimeout(function () { window.location.href = window.uploadCompleteRedirect || './?m=mine'; }, 800);
                }
            });
        },
        setButtonsState: function (queue) {
            const isUploading = !!(this.uploader && this.uploader.isUploading);
            const hasPending = queue.some(function (item) { return item.status === 'pending'; });
            const hasFinished = queue.some(function (item) { return item.status === 'completed' || item.status === 'error'; });
            ['btn-start', 'btn-start-bottom'].forEach(function (id) {
                const btn = document.getElementById(id);
                if (btn) btn.disabled = !hasPending || isUploading;
            });
            ['btn-clear', 'btn-clear-bottom'].forEach(function (id) {
                const btn = document.getElementById(id);
                if (btn) btn.disabled = !hasFinished;
            });
        },
        renderQueue: function (queue) {
            const container = document.getElementById('upload-file-list');
            const queueCount = document.getElementById('queue-count');
            const queueSummary = document.getElementById('queue-summary');
            if (!container) return;
            if (queueCount) queueCount.textContent = queue.length;
            if (queueSummary) queueSummary.textContent = buildQueueSummary(queue);
            this.setButtonsState(queue);
            if (queue.length === 0) {
                container.innerHTML = '<li class="queue-empty"><i class="fa fa-inbox"></i><strong>暂无上传任务</strong><span>拖入文件或文件夹，或点击上方区域开始</span></li>';
                return;
            }
            const self = this;
            container.innerHTML = queue.map(function (f) {
                const displayName = f.relativePath || f.file.name;
                const type = getFileIcon(displayName);
                const showSpeed = f.status === 'uploading' && f.speed && f.speed !== '0 B/s';
                return '<li class="queue-item" data-status="' + f.status + '">' +
                    '<span class="queue-file-icon' + (type.tone ? ' tone-' + type.tone : '') + '"><i class="fa ' + type.icon + '"></i></span>' +
                    '<div class="queue-main"><div class="queue-name-row">' +
                    '<span class="queue-name" title="' + escapeHtml(displayName) + '">' + escapeHtml(displayName) + '</span>' +
                    '<span class="queue-size">' + formatSize(f.file.size) + '</span></div>' +
                    '<div class="queue-progress"><span class="queue-progress-bar" style="width:' + f.progress + '%"></span></div>' +
                    '<div class="queue-meta"><span class="queue-status is-' + f.status + '">' + self.getStatusText(f.status) + '</span>' +
                    (showSpeed ? '<span class="queue-speed">' + escapeHtml(f.speed) + '</span>' : '') +
                    (f.status === 'error' && f.message ? '<span class="queue-error">' + escapeHtml(f.message) + '</span>' : '') +
                    '</div></div>' +
                    '<button type="button" class="queue-remove" onclick="uploadPage.removeItem(\'' + f.id + '\')" title="移除" aria-label="移除文件"><i class="fa fa-times"></i></button>' +
                    '</li>';
            }).join('');
        },
        removeItem: function (id) {
            if (!this.uploader) return;
            this.uploader.removeFile(id);
            this.renderQueue(this.uploader.queue);
        },
        clearCompleted: function () {
            if (!this.uploader) return;
            const queue = this.uploader.queue;
            for (let i = queue.length - 1; i >= 0; i--) {
                if (queue[i].status === 'completed' || queue[i].status === 'error') queue.splice(i, 1);
            }
            this.renderQueue(queue);
        }
    };
    window.uploadPage = uploadPage;
    document.addEventListener('DOMContentLoaded', function () { uploadPage.init(); });
})(window, document);
