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
    document.addEventListener('DOMContentLoaded', function () {
        uploadPage.init();
    });
})(window, document);
