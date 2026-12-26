(function (window, document) {
    'use strict';

    const KD = window.KD = window.KD || {};

    class BatchUploader {
        constructor(options) {
            this.options = Object.assign({
                concurrency: 3,
                chunkSize: 2 * 1024 * 1024,
                endpoints: {
                    pre_upload: 'upload.php?act=pre_upload',
                    upload_part: 'upload.php?act=upload_part',
                    complete_upload: 'upload.php?act=complete_upload'
                },
                showInHome: true,
                onQueueUpdate: () => {},
                onProgress: () => {},
                onSuccess: () => {},
                onError: () => {},
                onComplete: () => {}
            }, options);

            this.queue = [];
            this.activeUploads = 0;
            this.isUploading = false;
            const csrfEl = document.getElementById('csrf_token');
            this.csrf_token = csrfEl ? csrfEl.value : '';
        }

        setShowInHome(flag) {
            this.options.showInHome = !!flag;
        }

        addFiles(fileList, relativePaths) {
            const paths = relativePaths || [];
            for (let i = 0; i < fileList.length; i++) {
                const file = fileList[i];
                const id = 'file_' + Date.now() + '_' + Math.random().toString(36).slice(2, 11);
                this.queue.push({
                    id: id,
                    file: file,
                    relativePath: paths[i] || file.webkitRelativePath || file.name,
                    status: 'pending',
                    progress: 0,
                    speed: '0 B/s',
                    hash: null,
                    message: 'Waiting...'
                });
            }
            this.updateUI();
        }
        removeFile(id) {
            const index = this.queue.findIndex(f => f.id === id);
            if (index > -1) {
                this.queue.splice(index, 1);
                this.updateUI();
            }
        }
        start() {
            if (this.isUploading) return;
            this.isUploading = true;
            this.processQueue();
        }

        processQueue() {
            if (!this.isUploading) return;
            if (this.queue.every(f => f.status === 'completed' || f.status === 'error')) {
                this.isUploading = false;
                this.options.onComplete();
                return;
            }
            while (this.activeUploads < this.options.concurrency) {
                const fileItem = this.queue.find(f => f.status === 'pending');
                if (!fileItem) break;
                this.activeUploads++;
                this.uploadFile(fileItem).finally(() => {
                    this.activeUploads--;
                    this.processQueue();
                });
            }
        }

        async uploadFile(fileItem) {
            try {
                fileItem.status = 'hashing';
                fileItem.message = 'Calculating Hash...';
                this.updateUI();

                fileItem.hash = await this.calculateHash(fileItem.file);
                fileItem.status = 'uploading';
                fileItem.message = 'Preparing...';
                this.updateUI();

                const preRes = await this.preUpload(fileItem);
                if (preRes.code === 1) {
                    fileItem.status = 'completed';
                    fileItem.progress = 100;
                    fileItem.message = 'Instant Upload Success';
                    this.options.onSuccess(fileItem, preRes);
                    this.updateUI();
                    return;
                }
                fileItem.uploadId = preRes.upload_id || '';

                await this.uploadChunks(fileItem, preRes);

                fileItem.message = 'Finalizing...';
                this.updateUI();

                try {
                    const compRes = await this.completeUpload(fileItem.hash, fileItem.uploadId);
                    fileItem.status = 'completed';
                    fileItem.progress = 100;
                    fileItem.message = 'Success';
                    this.options.onSuccess(fileItem, compRes);
                } catch (err) {
                    throw new Error('Finalization failed: ' + err.message);
                }
            } catch (err) {
                fileItem.status = 'error';
                fileItem.message = err.message || 'Upload Failed';
                if (err.message && err.message.includes('Session') && (fileItem.retries || 0) < 2) {
                    fileItem.retries = (fileItem.retries || 0) + 1;
                    await new Promise(resolve => setTimeout(resolve, 1000));
                    return this.uploadFile(fileItem);
                }
                this.options.onError(fileItem, err);
            } finally {
                this.updateUI();
            }
        }

        async uploadChunks(fileItem, preRes) {
            const chunkSize = preRes.chunksize || this.options.chunkSize;
            const chunks = preRes.chunks || Math.ceil(fileItem.file.size / chunkSize);
            let loaded = 0;
            let lastTime = Date.now();
            let lastLoaded = 0;
            const uploadErrors = [];

            for (let chunk = 1; chunk <= chunks; chunk++) {
                if (fileItem.status === 'error') break;
                const start = (chunk - 1) * chunkSize;
                const end = Math.min(start + chunkSize, fileItem.file.size);
                const blob = fileItem.file.slice(start, end);
                try {
                    await this.uploadPart(blob, chunk, fileItem.hash, fileItem.uploadId, (e) => {
                        const totalLoaded = loaded + e.loaded;
                        const percent = Math.min(100, Math.round((totalLoaded / fileItem.file.size) * 100));
                        fileItem.progress = percent;
                        const now = Date.now();
                        if (now - lastTime >= 1000) {
                            const spd = (totalLoaded - lastLoaded) / ((now - lastTime) / 1000);
                            fileItem.speed = this.formatSize(spd) + '/s';
                            lastTime = now;
                            lastLoaded = totalLoaded;
                        }
                        this.options.onProgress(fileItem, percent, fileItem.speed);
                        this.updateUI();
                    });
                    loaded += blob.size;
                } catch (err) {
                    uploadErrors.push('Chunk ' + chunk + ': ' + err.message);
                }
            }
            if (uploadErrors.length > 0) {
                throw new Error('Upload failed: ' + uploadErrors.join('; '));
            }
        }

        calculateHash(file) {
            return new Promise((resolve, reject) => {
                const blobSlice = File.prototype.slice || File.prototype.mozSlice || File.prototype.webkitSlice;
                const chunkSize = 2097152;
                const chunks = Math.ceil(file.size / chunkSize);
                let currentChunk = 0;
                const spark = new window.SparkMD5.ArrayBuffer();
                const fileReader = new FileReader();

                function loadNext() {
                    const start = currentChunk * chunkSize;
                    const end = (start + chunkSize) >= file.size ? file.size : start + chunkSize;
                    fileReader.readAsArrayBuffer(blobSlice.call(file, start, end));
                }

                fileReader.onload = function (e) {
                    spark.append(e.target.result);
                    currentChunk++;
                    if (currentChunk < chunks) loadNext();
                    else resolve(spark.end());
                };
                fileReader.onerror = function () {
                    reject(new Error('Hash calculation failed'));
                };
                loadNext();
            });
        }
        preUpload(fileItem) {
            const formData = new FormData();
            formData.append('act', 'pre_upload');
            formData.append('name', fileItem.file.name);
            formData.append('hash', fileItem.hash);
            formData.append('size', fileItem.file.size);
            formData.append('csrf_token', this.csrf_token);
            formData.append('show', this.options.showInHome ? 1 : 0);
            const folderSelect = document.getElementById('folder_id');
            const folderId = folderSelect ? Number(folderSelect.value) || 0 : 0;
            if (folderId > 0) formData.append('folder_id', folderId);

            return fetch(this.options.endpoints.pre_upload, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(res => res.json())
                .then(res => {
                    if (res.code === 0 || res.code === 1) return res;
                    throw new Error(res.msg);
                });
        }

        uploadPart(blob, chunk, hash, uploadId, onProgress) {
            return new Promise((resolve, reject) => {
                const formData = new FormData();
                formData.append('act', 'upload_part');
                formData.append('file', blob);
                formData.append('hash', hash);
                formData.append('chunk', chunk);
                if (uploadId) formData.append('upload_id', uploadId);
                formData.append('csrf_token', this.csrf_token);

                const xhr = new XMLHttpRequest();
                xhr.open('POST', this.options.endpoints.upload_part);
                xhr.withCredentials = true;
                xhr.upload.onprogress = onProgress;
                xhr.onload = () => {
                    if (xhr.status !== 200) {
                        reject(new Error('HTTP Error ' + xhr.status));
                        return;
                    }
                    try {
                        const res = JSON.parse(xhr.responseText);
                        if (res.code === 0 || res.code === 1) resolve(res);
                        else reject(new Error(res.msg));
                    } catch (e) {
                        reject(new Error('Invalid JSON response'));
                    }
                };
                xhr.onerror = () => reject(new Error('Network Error'));
                xhr.send(formData);
            });
        }

        completeUpload(hash, uploadId) {
            return new Promise((resolve, reject) => {
                const formData = new FormData();
                formData.append('act', 'complete_upload');
                formData.append('hash', hash);
                if (uploadId) formData.append('upload_id', uploadId);
                formData.append('csrf_token', this.csrf_token);

                const tryComplete = (retryCount) => {
                    fetch(this.options.endpoints.complete_upload, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    })
                        .then(res => res.json())
                        .then(res => {
                            if (res.code === 1) {
                                resolve(res);
                                return;
                            }
                            reject(new Error(res.msg || '上传完成失败'));
                        })
                        .catch(err => {
                            if (retryCount < 2) {
                                setTimeout(() => tryComplete(retryCount + 1), 500);
                            } else {
                                reject(err);
                            }
                        });
                };
                tryComplete(0);
            });
        }

        updateUI() {
            if (this.options.onQueueUpdate) this.options.onQueueUpdate(this.queue);
        }

        formatSize(size) {
            if (size < 1024) return size.toFixed(2) + ' B';
            if (size < 1024 * 1024) return (size / 1024).toFixed(2) + ' KB';
            if (size < 1024 * 1024 * 1024) return (size / 1024 / 1024).toFixed(2) + ' MB';
            return (size / 1024 / 1024 / 1024).toFixed(2) + ' GB';
        }
    }

    KD.BatchUploader = BatchUploader;
})(window, document);
