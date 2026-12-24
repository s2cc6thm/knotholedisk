var xhr;
var isBlock = false;


function UploadFile(fileObj) {
	var fileObj = fileObj || $("#file")[0].files[0]; 
	if (typeof (fileObj) == "undefined" || fileObj.size <= 0) {
		return;
    }
    $("#success").hide();
    $("#error").hide();
	var size = fileObj.size;
	var units = 'B';
	if(size/1024>1){
		size = size/1024;
		units = 'KB';
	}
	if(size/1024>1){
		size = size/1024;
		units = 'MB';
	}
	if(size/1024>1){
		size = size/1024;
		units = 'GB';
	}
	var filesize = size.toFixed(2)+units;
	var url =  "./ajax.php?act=upload"; 

	var form = new FormData(); 
    form.append("file", fileObj); 
    form.append("show", $("#show").prop('checked')?1:0);
    form.append("ispwd", $("#ispwd").prop('checked')?1:0);
    form.append("pwd", $("#pwd").val());
    form.append("csrf_token", $("#csrf_token").val());

	xhr = new XMLHttpRequest();  
	xhr.open("post", url, true); 
	xhr.onload = function(evt) { 
        
        var nt = (new Date().getTime() - ot) / 1000;
        var data = evt.target.responseText;
        try{
            var json = JSON.parse(data);
            if(json.code == 0){
				var jumpurl = "file.php?hash="+json.hash;
				if($("#ispwd").prop('checked') && $("#pwd").val()!=''){
					jumpurl+='&pwd='+$("#pwd").val();
				}
                show_msg('上传成功！总用时：'+nt.toFixed(2)+'秒。正在跳转到文件查看页面...');
                setTimeout(function(){ window.location.href=jumpurl; }, 800);
            }else{
                show_msg(json.msg, 1);
            }
        }catch(e){
            show_msg('上传失败，请稍后再试或联系站长', 1);
        }
	};
    xhr.onerror = function(evt) { 
        show_msg('上传失败，请稍后再试或联系站长', 1);
	};

	xhr.upload.onprogress = progressFunction;
    xhr.upload.onloadstart = function(){
        isBlock = true;
		ot = new Date().getTime();   
        oloaded = 0;
        $("#progressBar").html('<div class="progress progress-striped active"><div class="progress-bar" style="width: 0%"></div></div><div class="row"><div class="col-xs-3" style="text-align:left;" id="percentage">0%</div><div class="col-xs-6 filename">'+fileObj.name+' ('+filesize+')</div><div class="col-xs-3" style="text-align:right;" id="uploadspeed">0 KB/s</div></div>');
	};

	xhr.send(form); 
}


function cancleUploadFile(){
    xhr.abort();
    $("#progressBar").html("");
	alert("已中止上传");
}


function progressFunction(evt) {
	
	if (evt.lengthComputable) {
        var percentage = Math.round(evt.loaded / evt.total * 100);
        $(".progress-bar").css("width", percentage + "%");
        $("#percentage").html(percentage + "%");
	}
	var nt = new Date().getTime();
	var pertime = (nt-ot)/1000; 
	ot = new Date().getTime(); 
	var perload = evt.loaded - oloaded; 
	oloaded = evt.loaded;
	
	var speed = perload/pertime;
	var bspeed = speed;
	var units = 'B/s';
	if(speed/1024>1){
		speed = speed/1024;
		units = 'KB/s';
	}
	if(speed/1024>1){
		speed = speed/1024;
		units = 'MB/s';
	}
	speed = speed.toFixed(2);
	
    var resttime = ((evt.total-evt.loaded)/bspeed).toFixed(2);
    $("#uploadspeed").html(speed+units);
	if(resttime==0)$(".progress-bar").html('正在保存中');
}

function show_msg(msg, error){
    isBlock=false;
    error = error || 0;
    $("#progressBar").hide();
    $("#progressBar").html('<div class="alert alert-dismissible alert-'+(error==1?'danger':'success')+'"><button type="button" class="close" data-dismiss="alert">×</button><strong>'+msg+'</strong></div>');
    $("#progressBar").fadeIn();
}

$(document).ready(function(){
	$("#uploadFile").click(function () {
        if(isBlock==true) return;
        $("#upload_block").html('<input type="file" id="file" name="myfile" onchange="UploadFile()" style="display:none"/>');
		$("#file").trigger("click");
    });
    $("#ispwd").click(function () {
        if ($(this).prop("checked")) {
            $("#pwd_frame").show();
        } else {
            $("#pwd_frame").hide();
        }
    });
	var fileInput = $("#fileInput");
	var elemetnNode="";
	
	fileInput.on("dragenter",function(e){
		elemetnNode=e.originalEvent.target;
		$("#uploadTitle").text("释放鼠标立即上传");
		$("#fileInput").css("background","#ccc");
	});
	
	fileInput.on("dragleave",function(e){
		if(elemetnNode===e.originalEvent.target){
			$("#uploadTitle").text("选择一个文件开始上传");
			$("#fileInput").css("background","#fff");
		}
	});
	
	fileInput.on('dragover', false).on("drop",function(e){
		$("#uploadTitle").text("选择一个文件开始上传");
		$("#fileInput").css("background","#fff");
		var fs = e.originalEvent.dataTransfer.files;
		if(fs.length>0){
			UploadFile(fs[0])
		}
		return false;
	});

	document.addEventListener('paste', function(e) {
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

		if (!file) {
			return;
		}
		UploadFile(file)
	});
})