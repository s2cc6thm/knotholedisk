(function (window) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const node = document.getElementById('upload-page-config');
    let redirect = 'guest.php';
    if (node) {
        try {
            const config = JSON.parse(node.textContent || '{}');
            redirect = config.redirect || 'guest.php';
        } catch (error) {
            redirect = 'guest.php';
        }
    }
    KD.uploadConfig = { redirect: redirect };
})(window);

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

(function (window) {
    'use strict';

    const KD = window.KD = window.KD || {};

    function filesFromFileList(fileList) {
        const files = [];
        if (!fileList) {
            return files;
        }
        for (let i = 0; i < fileList.length; i++) {
            files.push({
                file: fileList[i],
                path: fileList[i].webkitRelativePath || fileList[i].name
            });
        }
        return files;
    }

    function collectEntryFiles(entry, parentPath, collected) {
        if (!entry) {
            return Promise.resolve();
        }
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
                        if (!entries.length) {
                            resolve();
                            return;
                        }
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
                    if (items[i].kind !== 'file') {
                        continue;
                    }
                    const entry = items[i].webkitGetAsEntry();
                    if (entry) {
                        entries.push(entry);
                    }
                }
            }
            if (entries.length) {
                const collected = [];
                Promise.all(entries.map(function (entry) {
                    return collectEntryFiles(entry, '', collected);
                })).then(function () {
                    resolve(collected);
                }).catch(function () {
                    resolve(filesFromFileList(dataTransfer.files));
                });
                return;
            }
            resolve(filesFromFileList(dataTransfer.files));
        });
    }

    KD.uploadDragDrop = {
        filesFromFileList: filesFromFileList,
        collectDroppedFiles: collectDroppedFiles
    };
})(window);

(function (window, document) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const queue = KD.uploadQueue;
    const dragDrop = KD.uploadDragDrop;

    function bindClickIds(ids, handler) {
        ids.forEach(function (id) {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('click', handler);
            }
        });
    }

    const uploadPage = {
        uploader: null,
        fileTypes: queue.FILE_TYPES,
        formatSize: queue.formatSize,
        escapeHtml: KD.escapeHtml,
        getFileIcon: queue.getFileIcon,
        getStatusText: queue.getStatusText,

        init: function () {
            this.initUploader();
            this.bindDropZone();
            this.bindControls();
            this.renderQueue(this.uploader ? this.uploader.queue : []);
        },

        bindDropZone: function () {
            const self = this;
            const dropZone = document.getElementById('drop-zone');
            const fileInput = document.getElementById('file-input');
            const folderInput = document.getElementById('folder-input');
            if (!dropZone || !fileInput) {
                return;
            }

            dropZone.addEventListener('click', function (event) {
                const target = event.target instanceof Element ? event.target.closest('button, input') : null;
                if (target) {
                    return;
                }
                fileInput.click();
            });
            bindClickIds(['btn-pick-files'], function (event) {
                event.stopPropagation();
                fileInput.click();
            });
            if (folderInput) {
                bindClickIds(['btn-pick-folder'], function (event) {
                    event.stopPropagation();
                    folderInput.click();
                });
                folderInput.addEventListener('change', function () {
                    if (self.uploader && folderInput.files && folderInput.files.length > 0) {
                        self.addCollectedFiles(dragDrop.filesFromFileList(folderInput.files));
                    }
                    folderInput.value = '';
                });
            }
            fileInput.addEventListener('change', function () {
                if (self.uploader && fileInput.files && fileInput.files.length > 0) {
                    self.uploader.addFiles(fileInput.files);
                }
                fileInput.value = '';
            });
            ['dragenter', 'dragover', 'drop'].forEach(function (eventName) {
                document.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                });
            });
            document.addEventListener('dragover', function (event) {
                const types = (event.dataTransfer && event.dataTransfer.types) || [];
                if (types.indexOf('Files') > -1) {
                    dropZone.classList.add('drag-over');
                }
            });
            document.addEventListener('dragleave', function (event) {
                if (!event.relatedTarget) {
                    dropZone.classList.remove('drag-over');
                }
            });
            document.addEventListener('drop', function (event) {
                dropZone.classList.remove('drag-over');
                if (!event.dataTransfer || !self.uploader) {
                    return;
                }
                dragDrop.collectDroppedFiles(event.dataTransfer).then(function (collected) {
                    self.addCollectedFiles(collected);
                });
            });
        },

        bindControls: function () {
            const self = this;
            const showHomeCheckbox = document.getElementById('show-home-chk');
            if (showHomeCheckbox && self.uploader) {
                self.uploader.setShowInHome(showHomeCheckbox.checked);
                showHomeCheckbox.addEventListener('change', function () {
                    self.uploader.setShowInHome(showHomeCheckbox.checked);
                });
            }
            bindClickIds(['btn-start', 'btn-start-bottom'], function () {
                if (!self.uploader) {
                    return;
                }
                self.uploader.start();
                self.renderQueue(self.uploader.queue);
            });
            bindClickIds(['btn-clear', 'btn-clear-bottom'], function () {
                self.clearCompleted();
            });

            const listContainer = document.getElementById('upload-file-list');
            if (listContainer) {
                listContainer.addEventListener('click', function (event) {
                    const target = event.target instanceof Element ? event.target.closest('[data-remove-id]') : null;
                    if (!target) {
                        return;
                    }
                    const removeId = target.getAttribute('data-remove-id') || '';
                    if (removeId) {
                        self.removeItem(removeId);
                    }
                });
            }

            document.addEventListener('paste', function (event) {
                const clipboard = event.clipboardData || window.clipboardData;
                const items = (clipboard && clipboard.items) || [];
                for (let i = 0; i < items.length; i++) {
                    if (items[i].type.indexOf('text/') === -1) {
                        const file = items[i].getAsFile();
                        if (file && self.uploader) {
                            self.uploader.addFiles([file]);
                        }
                        break;
                    }
                }
            });
        },

        addCollectedFiles: function (collected) {
            if (!this.uploader || !collected || !collected.length) {
                return;
            }
            this.uploader.addFiles(
                collected.map(function (item) {
                    return item.file;
                }),
                collected.map(function (item) {
                    return item.path;
                })
            );
        },

        initUploader: function () {
            const self = this;
            if (self.uploader || typeof KD.BatchUploader !== 'function') {
                return;
            }
            const refresh = function () {
                self.renderQueue(self.uploader ? self.uploader.queue : []);
            };
            const config = KD.uploadConfig || {};
            self.uploader = new KD.BatchUploader({
                onQueueUpdate: function (items) {
                    self.renderQueue(items);
                },
                onProgress: refresh,
                onSuccess: refresh,
                onError: refresh,
                onComplete: function () {
                    refresh();
                    const failed = self.uploader.queue.filter(function (item) {
                        return item.status === 'error';
                    }).length;
                    if (failed > 0) {
                        if (typeof KD.notifyError === 'function') {
                            KD.notifyError(failed + ' 个文件上传失败，请查看队列中的错误信息');
                        }
                        return;
                    }
                    if (typeof KD.notifySuccess === 'function') {
                        KD.notifySuccess('全部文件上传完成');
                    }
                    window.setTimeout(function () {
                        window.location.href = config.redirect || './?m=mine';
                    }, 800);
                }
            });
        },

        setButtonsState: function (items) {
            const isUploading = !!(this.uploader && this.uploader.isUploading);
            const hasPending = items.some(function (item) {
                return item.status === 'pending';
            });
            const hasFinished = items.some(function (item) {
                return item.status === 'completed' || item.status === 'error';
            });
            ['btn-start', 'btn-start-bottom'].forEach(function (id) {
                const btn = document.getElementById(id);
                if (btn) {
                    btn.disabled = !hasPending || isUploading;
                }
            });
            ['btn-clear', 'btn-clear-bottom'].forEach(function (id) {
                const btn = document.getElementById(id);
                if (btn) {
                    btn.disabled = !hasFinished;
                }
            });
        },

        renderQueue: function (items) {
            const list = items || [];
            const container = document.getElementById('upload-file-list');
            const queueCount = document.getElementById('queue-count');
            const queueSummary = document.getElementById('queue-summary');
            if (!container) {
                return;
            }
            if (queueCount) {
                queueCount.textContent = String(list.length);
            }
            if (queueSummary) {
                queueSummary.textContent = queue.buildSummary(list);
            }
            this.setButtonsState(list);
            KD.clearNode(container);
            if (list.length === 0) {
                container.appendChild(queue.createEmptyItem());
                return;
            }
            const self = this;
            list.forEach(function (item) {
                container.appendChild(queue.createItem(item, self.getStatusText(item.status)));
            });
        },

        removeItem: function (id) {
            if (!this.uploader) {
                return;
            }
            this.uploader.removeFile(id);
            this.renderQueue(this.uploader.queue);
        },

        clearCompleted: function () {
            if (!this.uploader) {
                return;
            }
            const items = this.uploader.queue;
            for (let i = items.length - 1; i >= 0; i--) {
                if (items[i].status === 'completed' || items[i].status === 'error') {
                    items.splice(i, 1);
                }
            }
            this.renderQueue(items);
        }
    };

    KD.uploadPage = uploadPage;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            uploadPage.init();
        });
    } else {
        uploadPage.init();
    }
})(window, document);
