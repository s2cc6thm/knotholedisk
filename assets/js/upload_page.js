var uploadPage = {
    uploader: null,
    fileTypes: {
        image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico', 'avif'],
        video: ['mp4', 'mkv', 'avi', 'mov', 'wmv', 'flv', 'webm', 'm4v', 'ts'],
        audio: ['mp3', 'wav', 'flac', 'aac', 'ogg', 'm4a', 'wma'],
        archive: ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz', 'iso'],
        doc: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'md', 'csv', 'epub']
    },

    init: function () {
        var self = this;

        var folderSel = document.getElementById('folder_id');
        if (folderSel) {
            window.currentFolderId = parseInt(folderSel.value || '0') || 0;
            folderSel.addEventListener('change', function () {
                window.currentFolderId = parseInt(this.value || '0') || 0;
            });
        }

        self.initUploader();

        var dropZone = document.getElementById('drop-zone');
        var fileInput = document.getElementById('file-input');
        var folderInput = document.getElementById('folder-input');

        if (dropZone && fileInput) {
            dropZone.addEventListener('click', function (e) {
                if (e.target && e.target.closest && e.target.closest('button, input')) return;
                fileInput.click();
            });

            var pickFilesBtn = document.getElementById('btn-pick-files');
            if (pickFilesBtn) {
                pickFilesBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    fileInput.click();
                });
            }

            var pickFolderBtn = document.getElementById('btn-pick-folder');
            if (pickFolderBtn && folderInput) {
                pickFolderBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    folderInput.click();
                });
            }

            fileInput.addEventListener('change', function () {
                if (self.uploader && this.files && this.files.length > 0) {
                    self.uploader.addFiles(this.files);
                }
                this.value = '';
            });

            if (folderInput) {
                folderInput.addEventListener('change', function () {
                    if (self.uploader && this.files && this.files.length > 0) {
                        var files = [];
                        var paths = [];
                        for (var i = 0; i < this.files.length; i++) {
                            files.push(this.files[i]);
                            paths.push(this.files[i].webkitRelativePath || this.files[i].name);
                        }
                        self.uploader.addFiles(files, paths);
                    }
                    this.value = '';
                });
            }

            ['dragenter', 'dragover', 'drop'].forEach(function (evtName) {
                document.addEventListener(evtName, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                });
            });

            document.addEventListener('dragover', function (e) {
                var types = (e.dataTransfer && e.dataTransfer.types) || [];
                if (types.indexOf('Files') > -1) {
                    dropZone.classList.add('drag-over');
                }
            });

            document.addEventListener('dragleave', function (e) {
                if (!e.relatedTarget) {
                    dropZone.classList.remove('drag-over');
                }
            });

            document.addEventListener('drop', function (e) {
                dropZone.classList.remove('drag-over');
                if (!e.dataTransfer || !self.uploader) return;
                self.collectDroppedFiles(e.dataTransfer).then(function (collected) {
                    self.addCollectedFiles(collected);
                });
            });
        }

        var showHomeChk = document.getElementById('show-home-chk');
        if (showHomeChk && self.uploader) {
            self.uploader.setShowInHome(showHomeChk.checked);
            showHomeChk.addEventListener('change', function () {
                self.uploader.setShowInHome(this.checked);
            });
        }

        ['btn-start', 'btn-start-bottom'].forEach(function (id) {
            var btn = document.getElementById(id);
            if (btn) {
                btn.addEventListener('click', function () {
                    if (!self.uploader) return;
                    self.uploader.start();
                    self.renderQueue(self.uploader.queue);
                });
            }
        });

        ['btn-clear', 'btn-clear-bottom'].forEach(function (id) {
            var btn = document.getElementById(id);
            if (btn) {
                btn.addEventListener('click', function () {
                    self.clearCompleted();
                });
            }
        });

        document.addEventListener('paste', function (e) {
            var items = ((e.clipboardData || window.clipboardData).items) || [];
            var file = null;
            if (items && items.length) {
                for (var i = 0; i < items.length; i++) {
                    if (items[i].type.indexOf('text/') === -1) {
                        file = items[i].getAsFile();
                        break;
                    }
                }
            }
            if (file && self.uploader) {
                self.uploader.addFiles([file]);
            }
        });

        self.renderQueue(self.uploader.queue);
    },

    collectDroppedFiles: function (dataTransfer) {
        var self = this;
        return new Promise(function (resolve) {
            var items = dataTransfer && dataTransfer.items;
            var entries = [];
            if (items && items.length && typeof items[0].webkitGetAsEntry === 'function') {
                for (var i = 0; i < items.length; i++) {
                    if (items[i].kind !== 'file') continue;
                    var entry = items[i].webkitGetAsEntry();
                    if (entry) entries.push(entry);
                }
            }
            if (entries.length) {
                var collected = [];
                Promise.all(entries.map(function (entry) {
                    return self.collectEntryFiles(entry, '', collected);
                })).then(function () {
                    resolve(collected);
                }).catch(function () {
                    resolve(self.filesFromFileList(dataTransfer.files));
                });
                return;
            }
            resolve(self.filesFromFileList(dataTransfer.files));
        });
    },

    filesFromFileList: function (fileList) {
        var out = [];
        if (!fileList) return out;
        for (var i = 0; i < fileList.length; i++) {
            out.push({ file: fileList[i], path: fileList[i].webkitRelativePath || fileList[i].name });
        }
        return out;
    },

    collectEntryFiles: function (entry, parentPath, collected) {
        var self = this;
        if (!entry) return Promise.resolve();
        var path = parentPath ? parentPath + '/' + entry.name : entry.name;
        if (entry.isFile) {
            return new Promise(function (resolve) {
                entry.file(function (file) {
                    collected.push({ file: file, path: path });
                    resolve();
                }, function () {
                    resolve();
                });
            });
        }
        if (entry.isDirectory) {
            var reader = entry.createReader();
            return new Promise(function (resolve) {
                var readBatch = function () {
                    reader.readEntries(function (entries) {
                        if (!entries.length) {
                            resolve();
                            return;
                        }
                        Promise.all(entries.map(function (child) {
                            return self.collectEntryFiles(child, path, collected);
                        })).then(readBatch).catch(readBatch);
                    }, function () {
                        resolve();
                    });
                };
                readBatch();
            });
        }
        return Promise.resolve();
    },

    addCollectedFiles: function (collected) {
        if (!this.uploader || !collected || !collected.length) return;
        var files = [];
        var paths = [];
        for (var i = 0; i < collected.length; i++) {
            files.push(collected[i].file);
            paths.push(collected[i].path);
        }
        this.uploader.addFiles(files, paths);
    },

    initUploader: function () {
        var self = this;
        if (self.uploader) {
            return;
        }

        self.uploader = new BatchUploader({
            onQueueUpdate: function (queue) {
                self.renderQueue(queue);
            },
            onProgress: function () {
                self.renderQueue(self.uploader.queue);
            },
            onSuccess: function () {
                self.renderQueue(self.uploader.queue);
            },
            onError: function () {
                self.renderQueue(self.uploader.queue);
            },
            onComplete: function () {
                self.renderQueue(self.uploader.queue);
                var failed = 0;
                for (var i = 0; i < self.uploader.queue.length; i++) {
                    if (self.uploader.queue[i].status === 'error') failed++;
                }
                if (failed > 0) {
                    if (typeof layer !== 'undefined') {
                        layer.msg(failed + ' 个文件上传失败，请查看队列中的错误信息', {icon: 2});
                    }
                    return;
                }
                if (typeof layer !== 'undefined') {
                    layer.msg('全部文件上传完成', {icon: 1});
                }
                setTimeout(function () {
                    window.location.href = window.uploadCompleteRedirect || './?m=mine';
                }, 800);
            }
        });
    },

    formatSize: function (size) {
        if (size < 1024) return size + ' B';
        if (size < 1024 * 1024) return (size / 1024).toFixed(2) + ' KB';
        if (size < 1024 * 1024 * 1024) return (size / 1024 / 1024).toFixed(2) + ' MB';
        return (size / 1024 / 1024 / 1024).toFixed(2) + ' GB';
    },

    getStatusText: function (status) {
        var map = {
            'pending': '等待中',
            'hashing': '计算校验',
            'uploading': '上传中',
            'completed': '已完成',
            'error': '上传失败'
        };
        return map[status] || status;
    },

    getFileIcon: function (name) {
        var ext = (String(name).split('.').pop() || '').toLowerCase();
        var types = this.fileTypes;
        if (types.image.indexOf(ext) > -1) return { icon: 'fa-file-image-o', tone: 'image' };
        if (types.video.indexOf(ext) > -1) return { icon: 'fa-file-video-o', tone: 'video' };
        if (types.audio.indexOf(ext) > -1) return { icon: 'fa-file-audio-o', tone: 'audio' };
        if (types.archive.indexOf(ext) > -1) return { icon: 'fa-file-archive-o', tone: 'archive' };
        if (types.doc.indexOf(ext) > -1) return { icon: 'fa-file-text-o', tone: 'doc' };
        return { icon: 'fa-file-o', tone: '' };
    },

    setButtonsState: function (queue) {
        var self = this;
        var isUploading = !!(self.uploader && self.uploader.isUploading);
        var hasPending = false;
        var hasFinished = false;

        for (var i = 0; i < queue.length; i++) {
            if (queue[i].status === 'pending') hasPending = true;
            if (queue[i].status === 'completed' || queue[i].status === 'error') hasFinished = true;
        }

        ['btn-start', 'btn-start-bottom'].forEach(function (id) {
            var btn = document.getElementById(id);
            if (btn) btn.disabled = !hasPending || isUploading;
        });

        ['btn-clear', 'btn-clear-bottom'].forEach(function (id) {
            var btn = document.getElementById(id);
            if (btn) btn.disabled = !hasFinished;
        });
    },

    renderQueue: function (queue) {
        var container = document.getElementById('upload-file-list');
        var queueCount = document.getElementById('queue-count');
        var queueSummary = document.getElementById('queue-summary');
        if (!container) return;

        if (queueCount) {
            queueCount.textContent = queue.length;
        }

        if (queueSummary) {
            if (queue.length === 0) {
                queueSummary.textContent = '';
            } else {
                var totalSize = 0;
                var folders = {};
                for (var s = 0; s < queue.length; s++) {
                    totalSize += queue[s].file.size;
                    var path = queue[s].relativePath || queue[s].file.name;
                    var slash = path.indexOf('/');
                    if (slash > 0) folders[path.substring(0, slash)] = true;
                }
                var folderCount = Object.keys(folders).length;
                var summaryText = '共 ' + queue.length + ' 个文件';
                if (folderCount > 0) summaryText += '（来自 ' + folderCount + ' 个文件夹）';
                queueSummary.textContent = summaryText + ' · ' + this.formatSize(totalSize);
            }
        }

        this.setButtonsState(queue);

        if (queue.length === 0) {
            container.innerHTML = '<li class="queue-empty"><i class="fa fa-inbox"></i><strong>暂无上传任务</strong><span>拖入文件或文件夹，或点击上方区域开始</span></li>';
            return;
        }

        var html = '';
        for (var i = 0; i < queue.length; i++) {
            var f = queue[i];
            var statusText = this.getStatusText(f.status);
            var displayName = f.relativePath || f.file.name;
            var type = this.getFileIcon(displayName);
            var showSpeed = f.status === 'uploading' && f.speed && f.speed !== '0 B/s';

            html += '<li class="queue-item" data-status="' + f.status + '">';
            html += '<span class="queue-file-icon' + (type.tone ? ' tone-' + type.tone : '') + '"><i class="fa ' + type.icon + '"></i></span>';
            html += '<div class="queue-main">';
            html += '<div class="queue-name-row">';
            html += '<span class="queue-name" title="' + this.escapeHtml(displayName) + '">' + this.escapeHtml(displayName) + '</span>';
            html += '<span class="queue-size">' + this.formatSize(f.file.size) + '</span>';
            html += '</div>';
            html += '<div class="queue-progress"><span class="queue-progress-bar" style="width:' + f.progress + '%"></span></div>';
            html += '<div class="queue-meta">';
            html += '<span class="queue-status is-' + f.status + '">' + statusText + '</span>';
            if (showSpeed) {
                html += '<span class="queue-speed">' + this.escapeHtml(f.speed) + '</span>';
            }
            if (f.status === 'error' && f.message) {
                html += '<span class="queue-error">' + this.escapeHtml(f.message) + '</span>';
            }
            html += '</div>';
            html += '</div>';
            html += '<button type="button" class="queue-remove" onclick="uploadPage.removeItem(\'' + f.id + '\')" title="移除" aria-label="移除文件"><i class="fa fa-times"></i></button>';
            html += '</li>';
        }

        container.innerHTML = html;
    },

    escapeHtml: function (str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    },

    removeItem: function (id) {
        if (this.uploader) {
            this.uploader.removeFile(id);
            this.renderQueue(this.uploader.queue);
        }
    },

    clearCompleted: function () {
        if (!this.uploader) return;
        var queue = this.uploader.queue;
        for (var i = queue.length - 1; i >= 0; i--) {
            if (queue[i].status === 'completed' || queue[i].status === 'error') {
                queue.splice(i, 1);
            }
        }
        this.renderQueue(queue);
    }
};

document.addEventListener('DOMContentLoaded', function () {
    uploadPage.init();
});
