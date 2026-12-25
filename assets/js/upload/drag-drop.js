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
