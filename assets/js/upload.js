(function (window, document, $) {
    'use strict';

    let xhr = null;
    let isBlock = false;
    let ot = 0;
    let oloaded = 0;

    function formatUploadSize(bytes) {
        let size = bytes;
        let units = 'B';
        if (size / 1024 > 1) { size /= 1024; units = 'KB'; }
        if (size / 1024 > 1) { size /= 1024; units = 'MB'; }
        if (size / 1024 > 1) { size /= 1024; units = 'GB'; }
        return size.toFixed(2) + units;
    }

    function show_msg(msg, error) {
        isBlock = false;
        const isError = error || 0;
        $('#progressBar').hide();
        $('#progressBar').html('<div class="alert alert-dismissible alert-' + (isError == 1 ? 'danger' : 'success') + '"><button type="button" class="close" data-dismiss="alert">×</button><strong>' + msg + '</strong></div>');
        $('#progressBar').fadeIn();
    }

    function progressFunction(evt) {
        if (evt.lengthComputable) {
            const percentage = Math.round(evt.loaded / evt.total * 100);
            $('.progress-bar').css('width', percentage + '%');
            $('#percentage').html(percentage + '%');
        }
        const nt = Date.now();
        const pertime = (nt - ot) / 1000;
        ot = Date.now();
        const perload = evt.loaded - oloaded;
        oloaded = evt.loaded;

        let speed = perload / pertime;
        const bspeed = speed;
        let units = 'B/s';
        if (speed / 1024 > 1) { speed /= 1024; units = 'KB/s'; }
        if (speed / 1024 > 1) { speed /= 1024; units = 'MB/s'; }
        const resttime = ((evt.total - evt.loaded) / bspeed).toFixed(2);
        $('#uploadspeed').html(speed.toFixed(2) + units);
        if (resttime == 0) $('.progress-bar').html('正在保存中');
    }

    function UploadFile(fileObj) {
        const targetFile = fileObj || $('#file')[0].files[0];
        if (typeof targetFile === 'undefined' || targetFile.size <= 0) return;

        $('#success').hide();
        $('#error').hide();
        const filesize = formatUploadSize(targetFile.size);
        const form = new FormData();
        form.append('file', targetFile);
        form.append('show', $('#show').prop('checked') ? 1 : 0);
        form.append('ispwd', $('#ispwd').prop('checked') ? 1 : 0);
        form.append('pwd', $('#pwd').val());
        form.append('csrf_token', $('#csrf_token').val());

        xhr = new XMLHttpRequest();
        xhr.open('post', './ajax.php?act=upload', true);
        xhr.onload = function (evt) {
            const nt = (Date.now() - ot) / 1000;
            try {
                const json = JSON.parse(evt.target.responseText);
                if (json.code == 0) {
                    let jumpurl = 'file.php?hash=' + json.hash;
                    if ($('#ispwd').prop('checked') && $('#pwd').val() !== '') {
                        jumpurl += '&pwd=' + $('#pwd').val();
                    }
                    show_msg('上传成功！总用时：' + nt.toFixed(2) + '秒。正在跳转到文件查看页面...');
                    setTimeout(function () { window.location.href = jumpurl; }, 800);
                } else {
                    show_msg(json.msg, 1);
                }
            } catch (e) {
                show_msg('上传失败，请稍后再试或联系站长', 1);
            }
        };
        xhr.onerror = function () {
            show_msg('上传失败，请稍后再试或联系站长', 1);
        };
        xhr.upload.onprogress = progressFunction;
        xhr.upload.onloadstart = function () {
            isBlock = true;
            ot = Date.now();
            oloaded = 0;
            $('#progressBar').html('<div class="progress progress-striped active"><div class="progress-bar" style="width: 0%"></div></div><div class="row"><div class="col-xs-3" style="text-align:left;" id="percentage">0%</div><div class="col-xs-6 filename">' + targetFile.name + ' (' + filesize + ')</div><div class="col-xs-3" style="text-align:right;" id="uploadspeed">0 KB/s</div></div>');
        };
        xhr.send(form);
    }

    function cancleUploadFile() {
        if (xhr) xhr.abort();
        $('#progressBar').html('');
        window.alert('已中止上传');
    }

    $(document).ready(function () {
        $('#uploadFile').click(function () {
            if (isBlock) return;
            $('#upload_block').html('<input type="file" id="file" name="myfile" onchange="UploadFile()" style="display:none"/>');
            $('#file').trigger('click');
        });
        $('#ispwd').click(function () {
            if ($(this).prop('checked')) $('#pwd_frame').show();
            else $('#pwd_frame').hide();
        });
        const fileInput = $('#fileInput');
        let elementNode = '';
        fileInput.on('dragenter', function (e) {
            elementNode = e.originalEvent.target;
            $('#uploadTitle').text('释放鼠标立即上传');
            $('#fileInput').css('background', '#ccc');
        });
        fileInput.on('dragleave', function (e) {
            if (elementNode === e.originalEvent.target) {
                $('#uploadTitle').text('选择一个文件开始上传');
                $('#fileInput').css('background', '#fff');
            }
        });
        fileInput.on('dragover', false).on('drop', function (e) {
            $('#uploadTitle').text('选择一个文件开始上传');
            $('#fileInput').css('background', '#fff');
            const fs = e.originalEvent.dataTransfer.files;
            if (fs.length > 0) UploadFile(fs[0]);
            return false;
        });
        document.addEventListener('paste', function (e) {
            const items = ((e.clipboardData || window.clipboardData).items) || [];
            let file = null;
            for (let i = 0; i < items.length; i++) {
                if (items[i].type.indexOf('text/') === -1) {
                    file = items[i].getAsFile();
                    break;
                }
            }
            if (file) UploadFile(file);
        });
    });

    window.UploadFile = UploadFile;
    window.cancleUploadFile = cancleUploadFile;
    window.progressFunction = progressFunction;
    window.show_msg = show_msg;
})(window, document, window.jQuery);
