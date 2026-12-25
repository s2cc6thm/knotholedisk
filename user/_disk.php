<?php
include("./includes/common.php");

if(!$islogin2){
    header("Location: login.php");
    exit;
}

$csrf_token = csrf_token();

$title = '我的网盘 - ' . $conf['title'];
include SYSTEM_ROOT.'header.php';
?>
<link rel="stylesheet" href="../assets/css/disk.css?v=1">

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 32%; left: 82%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-cloud"></i> 文件管理</span>
            <h1 id="drive-title">我的网盘</h1>
            <p>文件、文件夹与共享内容都在这里统一管理。</p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip">当前目录 <b id="drive-total">0</b> 项</span>
        </div>
    </div>
</section>

<div id="drive-ui-v2">
    <input type="hidden" id="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div id="quota-alert" class="quota-alert"><i class="fa fa-exclamation-triangle"></i><span id="quota-msg"></span></div>
    <main class="drive-main">
        <div class="drive-toolbar"><div class="drive-toolbar-group"><div id="batch-actions"><button class="btn-disk" onclick="batchAction('copy')"><i class="fa fa-copy"></i>复制</button><button class="btn-disk" onclick="batchAction('move')"><i class="fa fa-arrows"></i>移动</button><button class="btn-disk btn-disk-danger" onclick="batchAction('delete')"><i class="fa fa-trash"></i>删除</button></div></div><div class="drive-toolbar-group"><button class="drive-tool" onclick="openSearchModal()"><i class="fa fa-search"></i>搜索</button><button class="drive-tool" onclick="loadFolder(currentFolderId)"><i class="fa fa-refresh"></i>刷新</button><button class="drive-tool drive-tool-add" type="button" onclick="openAddFileDialog()" aria-label="添加文件"><i class="fa fa-plus"></i>添加</button></div></div>
        <nav class="drive-path" id="breadcrumb" aria-label="文件路径"><a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a></nav>
        <table class="disk-table"><thead><tr><th><input type="checkbox" id="check-all" class="item-checkbox" aria-label="全选"></th><th>名称</th><th>大小</th><th>修改时间</th><th>操作</th></tr></thead><tbody id="file-list-body"><tr><td colspan="5" class="empty-state"><i class="fa fa-spinner fa-spin"></i><p>加载中...</p></td></tr></tbody></table>
    </main>
</div>
<div class="drive-selection-bar" id="selection-action-bar" hidden aria-label="已选项目操作"><div class="drive-selection-count"><span id="selected-item-count">0</span> 项已选</div><button type="button" class="drive-selection-action" onclick="shareSelectedItems()"><i class="fa fa-share-alt"></i><span>分享</span></button><button type="button" class="drive-selection-action" onclick="downloadSelectedItems()"><i class="fa fa-download"></i><span>下载</span></button><button type="button" class="drive-selection-action" onclick="batchAction('move')"><i class="fa fa-arrows"></i><span>移动</span></button><button type="button" class="drive-selection-action danger" onclick="batchAction('delete')"><i class="fa fa-trash"></i><span>删除</span></button><button type="button" class="drive-selection-action" onclick="openSelectedMoreActions()"><i class="fa fa-ellipsis-h"></i><span>更多</span></button></div><button class="drive-fab" type="button" onclick="openAddFileDialog()" aria-label="添加文件" aria-haspopup="dialog" title="添加文件"><i class="fa fa-plus"></i></button>
<div class="drive-add-dialog" id="add-file-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="add-file-title" onclick="if(event.target===this)closeAddFileDialog()"><div class="drive-add-card"><div class="drive-add-head"><div><h2 id="add-file-title">添加文件</h2><p>选择要执行的操作</p></div><button class="drive-dialog-close" type="button" onclick="closeAddFileDialog()" aria-label="关闭">×</button></div><div class="drive-add-options"><button class="drive-add-option" type="button" onclick="openUploadPage()"><span class="drive-add-icon"><i class="fa fa-cloud-upload"></i></span><span><strong>上传文件/文件夹</strong><small>进入上传页，选择文件或整个文件夹</small></span></button><button class="drive-add-option" type="button" onclick="createFolderFromDialog()"><span class="drive-add-icon"><i class="fa fa-folder-o"></i></span><span><strong>新建文件夹</strong><small>在当前目录创建文件夹</small></span></button><button class="drive-add-option" type="button" onclick="openTransferFromDialog()"><span class="drive-add-icon"><i class="fa fa-download"></i></span><span><strong>转存文件</strong><small>通过链接保存文件或文件夹</small></span></button></div></div></div><div class="context-menu-modern" id="context-menu">
    <ul>
        <li onclick="menuAction('rename')"><i class="fa fa-edit"></i> 重命名</li>
        <li onclick="menuAction('move')"><i class="fa fa-arrows"></i> 移动到</li>
        <li onclick="menuAction('copy')" id="menu-copy"><i class="fa fa-copy"></i> 复制到</li>
        <li onclick="menuAction('toggle_hide')" id="menu-hide"><i class="fa fa-eye-slash"></i> 隐藏/显示</li>
        <li onclick="menuAction('password')" id="menu-pwd"><i class="fa fa-lock"></i> 设置密码</li>
        <li onclick="menuAction('share')" id="menu-share"><i class="fa fa-share-alt"></i> 分享</li>
        <li class="danger" onclick="menuAction('delete')"><i class="fa fa-trash"></i> 删除</li>
    </ul>
</div>

<div class="drive-manage-dialog" id="drive-manage-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="drive-manage-title" onclick="if(event.target===this)closeManageDialog()">
    <div class="drive-manage-card">
        <div class="drive-manage-head">
            <div class="drive-manage-identity">
                <span class="drive-manage-icon" id="drive-manage-icon"><i class="fa fa-sliders"></i></span>
                <div class="drive-manage-titles">
                    <h2 id="drive-manage-title">管理项目</h2>
                    <p id="drive-manage-name"></p>
                    <span class="drive-manage-state" id="drive-manage-state" hidden></span>
                </div>
            </div>
            <button type="button" class="drive-dialog-close" aria-label="关闭管理弹窗" onclick="closeManageDialog()"><i class="fa fa-times"></i></button>
        </div>
        <div class="drive-manage-list" id="drive-manage-list"></div>
    </div>
</div>


<div id="folder-selector-tpl" style="display:none;">
    <div style="padding: 10px;">
        <div style="margin-bottom: 10px;">
            当前位置: <span id="fs-current-path">/</span>
            <button class="btn btn-xs btn-default pull-right" onclick="loadSelectorFolder(0)">根目录</button>
            <button class="btn btn-xs btn-default pull-right" onclick="loadSelectorFolder(fsCurrentParentId)" style="margin-right:5px;">上一级</button>
        </div>
        <div id="fs-tree" class="folder-tree-container"></div>
    </div>
</div>


<script src="https://s4.zstatic.net/ajax/libs/layer/3.1.1/layer.min.js"></script>
<script>
var currentFolderId = 0;
var currentRightClickItem = null; 
var fsCurrentFolderId = 0;
var fsCurrentParentId = 0;
var fsSelectedFolderId = null;
function toggleHide(id, btn, isManage) {
    var token = $('#csrf_token').val();
    if (!token) {
        token = $('input[name="csrf_token"]').val();
    }
    
    $.post('../ajax.php?act=toggle_hide', {id: id, csrf_token: token}, function(res){
        if(res.code == 0) {
            var toastText = res.hide == 1 ? '文件已隐藏' : '文件已显示';
            layer.msg(toastText, {icon: 1, time: 1400}, function(){
                closeManageDialog();
                loadFolder(currentFolderId);
            });
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json');
}

$(document).ready(function() {
    loadFolder(currentFolderId);

    $(document).on('click', function() {
        $('#context-menu').hide();
    });

    $('#check-all').change(function() {
        $('.item-checkbox').prop('checked', $(this).prop('checked'));
        updateBatchActions();
    });
    
    $(document).on('change', '.item-checkbox', function() {
        updateBatchActions();
    });

    var urlParams = new URLSearchParams(window.location.search);
    if(urlParams.get('open_upload') === '1') {
        window.location.href = '../upload.php?folder_id=' + encodeURIComponent(currentFolderId);
    }
});

function closeManageDialog() {
    var dialog = document.getElementById('drive-manage-dialog');
    if (!dialog) return;
    dialog.hidden = true;
    document.removeEventListener('keydown', handleManageDialogKeydown);
}

function handleManageDialogKeydown(event) {
    if (event.key === 'Escape') {
        closeManageDialog();
    }
}

function createManageItem(item) {
    var el;
    if (item.href) {
        el = document.createElement('a');
        el.href = item.href;
        el.target = '_blank';
        el.rel = 'noopener';
        el.addEventListener('click', function() {
            closeManageDialog();
        });
    } else {
        el = document.createElement('button');
        el.type = 'button';
        el.addEventListener('click', function() {
            closeManageDialog();
            item.run();
        });
    }
    el.className = 'drive-manage-item' + (item.danger ? ' danger' : '');
    el.setAttribute('data-action', item.key);
    var iconHtml = '<span class="drive-manage-item-icon"><i class="fa ' + item.icon + '"></i></span>';
    var labelHtml = '<span class="drive-manage-item-body"><strong>' + item.label + '</strong><small>' + item.desc + '</small></span>';
    el.innerHTML = iconHtml + labelHtml + '<i class="fa fa-angle-right drive-manage-item-arrow"></i>';
    return el;
}

function manageItem(type, id, name, sort, hash, hide, pay) {
    var dialog = document.getElementById('drive-manage-dialog');
    var list = document.getElementById('drive-manage-list');
    var title = document.getElementById('drive-manage-title');
    var nameEl = document.getElementById('drive-manage-name');
    var icon = document.getElementById('drive-manage-icon');
    var stateEl = document.getElementById('drive-manage-state');
    if (!dialog || !list) return;
    var isFolder = type === 'folder';
    var isPaid = Number(pay) === 1;
    var isHidden = Number(hide) === 1 || isPaid;
    var items = [];
    title.textContent = isFolder ? '管理文件夹' : '管理文件';
    nameEl.textContent = name || '';
    icon.innerHTML = isFolder ? '<i class="fa fa-folder-open-o"></i>' : '<i class="fa fa-file-o"></i>';
    if (stateEl) {
        if (isFolder) {
            stateEl.hidden = true;
            stateEl.className = 'drive-manage-state';
            stateEl.textContent = '';
        } else {
            stateEl.hidden = false;
            stateEl.className = 'drive-manage-state ' + (isHidden ? 'is-hidden' : 'is-visible');
            stateEl.innerHTML = '<i class="fa ' + (isHidden ? 'fa-eye-slash' : 'fa-eye') + '"></i>' + (isHidden ? '已隐藏' : '显示中');
        }
    }
    if (isFolder) {
        items = [
            {key: 'rename', icon: 'fa-edit', label: '重命名', desc: '修改文件夹名称', run: function() { promptRename('folder', id, name); }},
            {key: 'sort', icon: 'fa-sort-numeric-asc', label: '调整排序', desc: '设置文件夹显示顺序', run: function() { promptSort(id, sort || 0); }},
            {key: 'share', icon: 'fa-share-alt', label: '分享设置', desc: '配置分享链接与访问权限', run: function() { openShareSettings(id); }},
            {key: 'delete', icon: 'fa-trash', label: '删除', desc: '移入回收站', danger: true, run: function() { deleteItem('folder', id); }}
        ];
    } else {
        items = [
            {key: 'view', icon: 'fa-eye', label: '查看文件', desc: '在新窗口打开文件查看页', href: '../file.php?hash=' + encodeURIComponent(hash || '') + '&from=disk'},
            isPaid ? {key: 'hide', icon: 'fa-lock', label: '已隐藏（付费文件）', desc: '付费文件不在文件广场展示，取消付费后可恢复显示', run: function() { layer.msg('付费文件默认为隐藏状态，请先取消付费', {icon: 1}); }} : {key: 'hide', icon: isHidden ? 'fa-eye' : 'fa-eye-slash', label: isHidden ? '显示文件' : '隐藏文件', desc: isHidden ? '当前已隐藏，点击后在列表中显示' : '当前显示中，点击后在列表中隐藏', run: function() { toggleHide(id, null, true); }},
            {key: 'delete', icon: 'fa-trash', label: '删除', desc: '移入回收站', danger: true, run: function() { deleteItem('file', id, hash); }}
        ];
    }
    list.innerHTML = '';
    items.forEach(function(item) {
        list.appendChild(createManageItem(item));
    });
    dialog.hidden = false;
    document.addEventListener('keydown', handleManageDialogKeydown);
}

function promptRename(type, id, name) {
    layer.closeAll('page');
    layer.prompt({title: '重命名', value: name}, function(value, index){
        var act = type == 'folder' ? 'rename' : 'rename_file';
        var data = type == 'folder' ? {folder_id: id, new_name: value} : {file_id: id, new_name: value};
        $.post('../ajax.php?act='+act, data, function(res){
            if(res.code == 0) { 
                layer.msg('重命名成功', {icon: 1, time: 1200}, function(){
                    loadFolder(currentFolderId);
                });
            }
            else layer.msg(res.msg, {icon: 2});
            layer.close(index);
        }, 'json');
    });
}

function promptSort(id, currentSort) {
    layer.closeAll('page');
    layer.prompt({title: '输入排序 (1-999, 小号在前)', value: currentSort}, function(value, index){
        var sort = parseInt(value);
        if(isNaN(sort) || sort < 1 || sort > 999) {
            layer.msg('请输入1-999之间的数字', {icon: 2});
            return;
        }
        $.post('../ajax.php?act=sort', {folder_id: id, sort: sort}, function(res){
            if(res.code == 0) { 
                layer.msg('设置成功', {icon: 1, time: 1200}, function(){
                    loadFolder(currentFolderId);
                });
            }
            else layer.msg(res.msg, {icon: 2});
            layer.close(index);
        }, 'json');
    });
}

function openAddFileDialog() { var dialog=document.getElementById('add-file-dialog'); dialog.hidden=false; document.body.style.overflow='hidden'; dialog.querySelector('.drive-dialog-close').focus(); }
function closeAddFileDialog() { document.getElementById('add-file-dialog').hidden=true; document.body.style.overflow=''; }
function openUploadPage() { closeAddFileDialog(); window.location.href = '../upload.php?folder_id=' + encodeURIComponent(currentFolderId); }
function createFolderFromDialog() { closeAddFileDialog(); createFolder(); }
function openTransferFromDialog() { closeAddFileDialog(); openTransferModal(); }
document.addEventListener('keydown', function(event){ if(event.key==='Escape' && !document.getElementById('add-file-dialog').hidden) closeAddFileDialog(); });

function selectedDriveItems(){var items=[];jQuery('.item-checkbox[data-id]:checked').each(function(){var b=jQuery(this);items.push({type:String(b.data('type')),id:Number(b.data('id')),hash:String(b.data('hash')||''),name:b.closest('tr').find('.name-text').text().trim()});});return items;}
function selectedSingleFile(){var items=selectedDriveItems();if(items.length!==1||items[0].type!=='file'){layer.msg('该操作需要先选择一个文件',{icon:2});return null;}return items[0];}
function updateBatchActions(){var items=selectedDriveItems();jQuery('#batch-actions').hide();jQuery('#selection-action-bar').prop('hidden',items.length===0);jQuery('#selected-item-count').text(items.length);}
function copyDriveText(text,done){if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(text).then(done).catch(function(){layer.prompt({title:'复制分享链接',value:text,formType:0});});}else layer.prompt({title:'复制分享链接',value:text,formType:0});}
function shareSelectedItems(){var item=selectedSingleFile();if(!item)return;jQuery.post('../ajax.php?act=get_file_share_info',{file_id:item.id},function(res){if(res.code!==0){layer.msg(res.msg||'获取分享链接失败',{icon:2});return;}copyDriveText(res.data.share_link,function(){layer.msg('分享链接已复制',{icon:1,time:1600});});},'json');}
function downloadSelectedItems(){var items=selectedDriveItems();if(!items.length)return;if(items.some(function(item){return item.type!=='file';})){layer.msg('下载仅支持文件，请取消文件夹选择后重试',{icon:2});return;}items.forEach(function(item){window.open('../down.php?hash='+encodeURIComponent(item.hash),'_blank');});}
function openSelectedMoreActions(){var item=selectedSingleFile();if(!item)return;layer.open({type:1,title:'更多操作',area:['300px','auto'],shadeClose:true,content:'<div class="drive-more-menu"><button type="button" onclick="renameSelectedFile()"><i class="fa fa-edit"></i>重命名</button><button type="button" onclick="editSelectedFileAnnouncement()"><i class="fa fa-bullhorn"></i>编辑文件公告</button></div>'});}
function renameSelectedFile(){var item=selectedSingleFile();if(!item)return;layer.closeAll();promptRename('file',item.id,item.name);}
function editSelectedFileAnnouncement(){var item=selectedSingleFile();if(!item)return;jQuery.post('../ajax.php?act=get_file_share_info',{file_id:item.id},function(res){if(res.code!==0){layer.msg(res.msg||'读取文件公告失败',{icon:2});return;}var data=res.data,notice=jQuery('<div>').text(data.share_notice||'').html();layer.open({type:1,title:'编辑文件公告',area:['min(92vw,560px)','auto'],content:'<div style="padding:18px"><p style="color:#718096;font-size:13px">公告会显示在该文件的分享页面。</p><textarea id="file-share-notice" class="form-control" rows="7" maxlength="20000" placeholder="输入文件公告（支持 HTML 标签）">'+notice+'</textarea></div>',btn:['保存','取消'],yes:function(index){jQuery.post('../ajax.php?act=set_file_share',{file_id:item.id,share_type:data.share_type,share_notice:jQuery('#file-share-notice').val(),direct_share_enabled:data.direct_share_enabled,normal_share_enabled:data.normal_share_enabled,share_expiry:'keep'},function(saveRes){if(saveRes.code===0){layer.close(index);layer.msg('文件公告已保存',{icon:1});}else layer.msg(saveRes.msg||'保存失败',{icon:2});},'json');}});},'json');}
function batchAction(action) {
    var folderIds = [];
    var fileIds = [];
    
    $('.item-checkbox:checked').each(function(){
        var type = $(this).data('type');
        var id = $(this).data('id');
        if(type == 'folder') folderIds.push(id);
        else fileIds.push(id);
    });
    
    if(folderIds.length == 0 && fileIds.length == 0) {
        layer.msg('请选择要操作的项目', {icon: 2});
        return;
    }
    
    if(action == 'delete') {
        layer.confirm('确定要删除选中的 '+(folderIds.length+fileIds.length)+' 项吗？', {icon: 3}, function(index){
            var loadIndex = layer.load(1);
            $.post('../ajax.php?act=batch_delete', {folder_ids: folderIds, file_ids: fileIds}, function(res){
                layer.close(loadIndex);
                if(res.code == 0) {
                    layer.msg('删除成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId);
                        $('#check-all').prop('checked', false);
                        updateBatchActions();
                    });
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
            }, 'json');
            layer.close(index);
        });
    } else if(action == 'move' || action == 'copy') {
        openFolderSelector(function(targetId){
            var loadIndex = layer.load(1);
            var act = action == 'move' ? 'move' : 'batch_copy';
            
            if(action == 'copy' && folderIds.length > 0) {
                layer.msg('暂不支持复制文件夹，仅复制文件', {icon: 2});
                if(fileIds.length == 0) { layer.close(loadIndex); return; }
            }
            
            var data = {target_id: targetId};
            if(action == 'move') {
                data.folder_ids = folderIds;
                data.file_ids = fileIds;
            } else {
                data.file_ids = fileIds;
            }
            
            $.post('../ajax.php?act='+act, data, function(res){
                layer.close(loadIndex);
                if(res.code == 0) {
                    layer.msg('操作成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId);
                        $('#check-all').prop('checked', false);
                        updateBatchActions();
                    });
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
            }, 'json');
        });
    }
}

function openSearchModal() {
    layer.prompt({title: '搜索文件', formType: 0}, function(value, index){
        layer.close(index);
        doSearch(value);
    });
}

function doSearch(kw) {
    if(!kw) {
        loadFolder(currentFolderId);
        return;
    }
    
    var loadIndex = layer.load(1);
    $.get('../ajax.php', {act: 'list', kw: kw, t: new Date().getTime()}, function(res) {
        layer.close(loadIndex);
        if(res.code == 0) {
            renderList(res);
            $('#breadcrumb').html('<a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a><span class="separator"><i class="fa fa-angle-right"></i></span><span class="current">搜索结果: "'+kw+'"</span>');
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        layer.msg('搜索失败', {icon: 2});
    });
}

function loadFolder(folderId, callback) {
    currentFolderId = folderId;
    var loadIndex = layer.load(1);
    
    $.get('../ajax.php', {act: 'list', parent_id: folderId, t: new Date().getTime()}, function(res) {
        layer.close(loadIndex);
        if(res.code == 0) {
            renderList(res);
            if (typeof callback === 'function') callback();
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        layer.msg('加载失败', {icon: 2});
    });
}

function driveFileTone(f){
    var type=String(f.type||'').toLowerCase(),name=String(f.name||''),m=name.match(/\.([a-z0-9]+)$/i),ext=(m?m[1]:type).toLowerCase();
    var groups={
        image:['png','jpg','jpeg','gif','bmp','webp','ico','svg','svgz','tif','tiff','heic','avif','psd'],
        video:['mp4','webm','flv','mov','3gp','avi','mpg','mpeg','wmv','mkv','ts','m4v','rmvb','ogv'],
        audio:['mp3','wav','wma','ogg','m4a','flac','ape','aac','mid','aif','au'],
        pdf:['pdf'],
        word:['doc','docx','rtf','wps','odt','xps'],
        excel:['xls','xlsx','ods','csv'],
        ppt:['ppt','pptx','pptm','odp'],
        archive:['zip','7z','rar','tgz','gz','xz','tar','jar','iso','cab','bz2'],
        code:['php','py','js','css','html','htm','json','xml','sql','java','go','c','cpp','h','sh','bat','rb','ts','vue','yml','yaml'],
        text:['txt','log','md','ini','conf','config']
    };
    var icons={image:'fa-file-image-o',video:'fa-file-video-o',audio:'fa-file-audio-o',pdf:'fa-file-pdf-o',word:'fa-file-word-o',excel:'fa-file-excel-o',ppt:'fa-file-powerpoint-o',archive:'fa-file-archive-o',code:'fa-file-code-o',text:'fa-file-text-o',file:'fa-file-o'};
    var tone='file';
    if(type.indexOf('image/')===0) tone='image';
    else if(type.indexOf('video/')===0) tone='video';
    else if(type.indexOf('audio/')===0) tone='audio';
    else { for (var k in groups) { if (groups[k].indexOf(ext)!==-1) { tone=k; break; } } }
    return {tone:tone,icon:icons[tone]||'fa-file-o'};
}

function driveFileVisual(f){
    var meta=driveFileTone(f),images=['png','jpg','jpeg','gif','webp','bmp','svg','avif','heic','ico'];
    var type=String(f.type||'').toLowerCase(),name=String(f.name||''),m=name.match(/\.([a-z0-9]+)$/i),ext=(m?m[1]:type).toLowerCase();
    if(type.indexOf('image/')===0||images.indexOf(ext)!==-1)return '<div class="file-icon is-image image-preview"><img src="../thumb.php?id='+encodeURIComponent(f.id)+'" alt="" loading="lazy"></div>';
    return '<div class="file-icon is-'+meta.tone+'"><i class="fa '+meta.icon+'"></i></div>';
}
function renderList(data) {
    if(data.quota && data.quota.code !== 0) {
        $('#quota-msg').text(data.quota.msg);
        $('#quota-alert').css('display', 'flex');
    } else {
        $('#quota-alert').hide();
    }

    var html = '';
    
    var bcHtml = '<a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a>';
    if(data.path) {
        data.path.forEach(function(p) {
            bcHtml += '<span class="separator"><i class="fa fa-angle-right"></i></span>';
            bcHtml += '<a href="javascript:loadFolder('+p.folder_id+')">'+p.name+'</a>';
        });
    }
    $('#breadcrumb').html(bcHtml);

    if(data.folders && Array.isArray(data.folders)) {
        data.folders.forEach(function(f) {
            html += '<tr oncontextmenu="showContextMenu(event, \'folder\', '+f.folder_id+', \''+f.name+'\')">';
            html += '<td><input type="checkbox" class="item-checkbox" data-type="folder" data-id="'+f.folder_id+'"></td>';
            html += '<td onclick="loadFolder('+f.folder_id+')"><div class="file-name"><div class="folder-icon"><i class="fa fa-folder"></i></div><span class="name-text">'+f.name+'</span></div></td>';
            html += '<td class="file-size">-</td>';
            html += '<td class="file-time">'+f.updated_at+'</td>';
            html += '<td><button class="btn-manage-modern" onclick="event.stopPropagation(); manageItem(\'folder\', '+f.folder_id+', \''+f.name+'\', '+f.sort+')"><i class="fa fa-cog"></i> 管理</button></td>';
            html += '</tr>';
        });
    }

    if(data.files) {
        data.files.forEach(function(f) {
            html += '<tr oncontextmenu="showContextMenu(event, \'file\', '+f.id+', \''+f.name+'\', \''+f.hash+'\')">';
            html += '<td><input type="checkbox" class="item-checkbox" data-type="file" data-id="'+f.id+'" data-hash="'+f.hash+'"></td>';
            html += '<td><a href="../file.php?hash='+f.hash+'&from=disk" target="_blank"><div class="file-name">'+driveFileVisual(f)+'<span class="name-text">'+f.name+'</span>'+((f.hide == 1 || f.pay_enabled == 1) ? '<span class="drive-hidden-badge"><i class="fa fa-eye-slash"></i>已隐藏</span>' : '')+'</div></a></td>';
            html += '<td class="file-size">'+formatSize(f.size)+'</td>';
            html += '<td class="file-time">'+f.addtime+'</td>';
            html += '<td><button class="btn-manage-modern" onclick="event.stopPropagation(); manageItem(\'file\', '+f.id+', \''+f.name+'\', 0, \''+f.hash+'\', '+((f.hide == 1 || f.pay_enabled == 1) ? 1 : 0)+', '+(f.pay_enabled == 1 ? 1 : 0)+')"><i class="fa fa-cog"></i> 管理</button></td>';
            html += '</tr>';
        });
    }
    
    if(html == '') {
        html = '<tr class="empty-row"><td colspan="5"><div class="empty-state"><i class="fa fa-folder-open-o"></i><p>空文件夹</p><span>当前目录还没有文件，点击「添加」上传文件</span></div></td></tr>';
    }

    $('#file-list-body').html(html);
    $('#check-all').prop('checked',false);
    var totalItems = 0;
    if (data.folders && Array.isArray(data.folders)) totalItems += data.folders.length;
    if (data.files && Array.isArray(data.files)) totalItems += data.files.length;
    $('#drive-total').text(totalItems);
    updateBatchActions();
}

function formatSize(size) {
    if (size < 1024) return size + ' B';
    if (size < 1024 * 1024) return (size / 1024).toFixed(2) + ' KB';
    if (size < 1024 * 1024 * 1024) return (size / 1024 / 1024).toFixed(2) + ' MB';
    return (size / 1024 / 1024 / 1024).toFixed(2) + ' GB';
}

function createFolder() {
    layer.prompt({title: '请输入文件夹名称', offset: 'auto'}, function(value, index, elem){
        $.post('../ajax.php?act=create', {name: value, parent_id: currentFolderId}, function(res) {
            if(res.code == 0) {
                layer.msg('创建成功', {icon: 1, time: 1400}, function(){
                    loadFolder(currentFolderId, function() {
                        setTimeout(function(){
                            var $row = $('#file-list-body tr').filter(function() {
                                return $(this).find('td:nth-child(2)').text().trim() === value;
                            });
                            if($row.length > 0) {
                                $row.addClass('new-item-highlight');
                                $('html, body').animate({
                                    scrollTop: $row.offset().top - 100
                                }, 500);
                            }
                        }, 200);
                    });
                });
            } else {
                layer.msg(res.msg, {icon: 2});
            }
            layer.close(index);
        }, 'json');
    });
}

function deleteItem(type, id, hash) {
    var msg = type == 'folder' ? '确定要删除该文件夹及其内容吗？' : '确定要删除该文件吗？';
    layer.confirm(msg, {icon: 3}, function(index){
        if(type == 'folder') {
            $.post('../ajax.php?act=delete', {folder_id: id}, function(res) {
                if(res.code == 0) { 
                    layer.msg('删除成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId); 
                        $('#context-menu').hide();
                        closeManageDialog();
                    }); 
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
                layer.close(index);
            }, 'json');
        } else {
            var token = $('#csrf_token').val();
            $.post('../ajax.php?act=deleteFile', {hash: hash, csrf_token: token}, function(res) {
                if(res.code == 0) { 
                    layer.msg('删除成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId); 
                        $('#context-menu').hide();
                        closeManageDialog();
                    }); 
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
                layer.close(index);
            }, 'json');
        }
    });
}

function showContextMenu(e, type, id, name, hash) {
    e.preventDefault();
    currentRightClickItem = {type: type, id: id, name: name, hash: hash};
    $('#context-menu').css({
        top: e.pageY + 'px',
        left: e.pageX + 'px'
    }).show();
    
    if (type == 'file') {
        $('#menu-pwd').show();
        $('#menu-copy').show();
    } else {
        $('#menu-pwd').hide();
        $('#menu-copy').hide();
    }
}

function quickAction(action, type, id, name) {
    currentRightClickItem = {type: type, id: id, name: name};
    menuAction(action);
}

function menuAction(action) {
    if(!currentRightClickItem) return;
    var item = currentRightClickItem;
    
    if(action == 'share') {
        if(item.type == 'folder') {
            openShareSettings(item.id);
        } else {
            layer.msg('只有文件夹可以设置分享', {icon: 2});
        }
    } else if(action == 'rename') {
        if(item.type == 'folder') {
            layer.prompt({title: '重命名', value: item.name}, function(value, index){
                $.post('../ajax.php?act=rename', {folder_id: item.id, new_name: value}, function(res){
                    if(res.code == 0) { 
                        layer.msg('重命名成功', {icon: 1, time: 1200}, function(){
                            loadFolder(currentFolderId);
                        }); 
                    }
                    else layer.msg(res.msg, {icon: 2});
                    layer.close(index);
                }, 'json');
            });
        } else {
             layer.prompt({title: '重命名文件', value: item.name}, function(value, index){
                $.post('../ajax.php?act=rename_file', {file_id: item.id, new_name: value}, function(res){
                    if(res.code == 0) { 
                        layer.msg('重命名成功', {icon: 1, time: 1200}, function(){
                            loadFolder(currentFolderId);
                        }); 
                    }
                    else layer.msg(res.msg, {icon: 2});
                    layer.close(index);
                }, 'json');
            });
        }
    } else if(action == 'password') {
         if(item.type == 'file') {
             $.post('../ajax.php?act=get_password', {file_id: item.id}, function(res){
                 var oldPwdVal = '';
                 if(res.code == 0 && res.password) {
                     oldPwdVal = res.password;
                 }
                 
                 layer.open({
                     type: 1,
                     title: '设置/修改密码',
                     content: '<div style="padding:20px"><input type="text" id="old_pwd" class="form-control" placeholder="原密码(若无留空)" value="'+oldPwdVal+'"><br><input type="password" id="new_pwd" class="form-control" placeholder="新密码(留空则清除)"></div>',
                     btn: ['确定', '取消'],
                     yes: function(index, layero){
                         var oldPwd = $('#old_pwd').val();
                         var newPwd = $('#new_pwd').val();
                         $.post('../ajax.php?act=set_password', {file_id: item.id, password: newPwd, old_password: oldPwd}, function(res){
                             if(res.code == 0) { layer.msg('设置成功', {icon: 1, time: 1200}, function(){ layer.close(index); }); }
                             else layer.msg(res.msg, {icon: 2});
                         }, 'json');
                     }
                 });
             }, 'json');
         }
    } else if(action == 'delete') {
        if(item.type == 'folder') deleteItem('folder', item.id);
        else deleteItem('file', item.id, item.hash);
    } else if(action == 'toggle_hide') {
        toggleHide(item.id, null, true);
    } else if(action == 'move' || action == 'copy') {
        openFolderSelector(function(targetId){
            if (action == 'move') {
                 var data = {target_id: targetId};
                 if(item.type == 'folder') data.folder_ids = [item.id];
                 else data.file_ids = [item.id];
                 
                 $.post('../ajax.php?act=move', data, function(res){
                     if(res.code == 0) { 
                         layer.msg('移动成功', {icon: 1, time: 1200}, function(){
                             loadFolder(currentFolderId);
                         }); 
                     }
                     else layer.msg(res.msg, {icon: 2});
                 }, 'json');
            } else if (action == 'copy') {
                 if (item.type == 'file') {
                     $.post('../ajax.php?act=batch_copy', {file_ids: [item.id], target_id: targetId}, function(res){
                         if(res.code == 0) { layer.msg('复制成功', {icon: 1, time: 1200}); loadFolder(currentFolderId); }
                         else layer.msg(res.msg, {icon: 2});
                     }, 'json');
                 } else {
                     layer.msg('暂不支持文件夹复制', {icon: 2});
                 }
            }
        });
    }
}

function openFolderSelector(callback) {
    fsSelectedFolderId = null;
    fsCurrentFolderId = 0;
    
    layer.open({
        type: 1,
        skin: 'layer-no-padding',
        title: '选择目标文件夹',
        area: ['300px', '400px'],
        content: $('#folder-selector-tpl').html(),
        btn: ['确定', '取消'],
        success: function(layero, index){
            loadSelectorFolder(0);
        },
        yes: function(index, layero){
            if (fsSelectedFolderId === null) {
                layer.msg('请选择一个文件夹', {icon: 2});
                return;
            }
            callback(fsSelectedFolderId);
            layer.close(index);
        }
    });
}

function loadSelectorFolder(folderId) {
    fsCurrentFolderId = folderId;
    $('#fs-tree').html('<div style="text-align:center;padding:10px;"><i class="fa fa-spinner fa-spin"></i> 加载中...</div>');
    
    $.get('../ajax.php', {act: 'list', parent_id: folderId}, function(res) {
        if(res.code == 0) {
            var pathStr = '/';
            if (res.path && res.path.length > 0) {
                pathStr = '';
                res.path.forEach(function(p){ pathStr += '/' + p.name; });
            }
            if (res.path && res.path.length > 0) {
                var current = res.path[res.path.length-1];
                fsCurrentParentId = current.parent_id;
            } else {
                fsCurrentParentId = 0;
            }
            
            var $container = $('.layui-layer-content');
            $container.find('#fs-current-path').text(pathStr);
            $container.find('button[onclick*="loadSelectorFolder(fsCurrentParentId)"]').attr('onclick', 'loadSelectorFolder('+fsCurrentParentId+')');

            var html = '';
            html += '<div class="folder-tree-item" onclick="selectFsItem('+folderId+', this)">';
            html += '<i class="fa fa-folder-open"></i> . (当前文件夹)';
            html += '</div>';
            
            if(res.folders) {
                res.folders.forEach(function(f) {
                    html += '<div class="folder-tree-item" onclick="selectFsItem('+f.folder_id+', this)" ondblclick="loadSelectorFolder('+f.folder_id+')">';
                    html += '<i class="fa fa-folder"></i> '+f.name;
                    html += '<button class="btn btn-xs btn-default pull-right" onclick="event.stopPropagation();loadSelectorFolder('+f.folder_id+')">进入</button>';
                    html += '</div>';
                });
            }
            $container.find('#fs-tree').html(html);
        } else {
            $('.layui-layer-content').find('#fs-tree').html('<div class="text-danger">加载失败</div>');
        }
    }, 'json');
}

function selectFsItem(folderId, elem) {
    $('.folder-tree-item').removeClass('selected');
    $(elem).addClass('selected');
    fsSelectedFolderId = folderId;
}

function openShareSettings(folderId) {
    layer.closeAll('page');
    var loadIndex = layer.load(1);
    
    $.post('../ajax.php?act=get_share_info', {folder_id: folderId}, function(res) {
        layer.close(loadIndex);
        if(res.code !== 0) {
            layer.msg(res.msg, {icon: 2});
            return;
        }
        
        var data = res.data;
        var shareUrl = window.location.origin + '/folder.php?key=' + encodeURIComponent(data.share_key);
        
        var html = '<div class="share-settings-modal">';
        html += '<div class="share-settings-scroll">';
        html += '<div class="share-section">';
        html += '<h4><i class="fa fa-link"></i> 分享链接</h4>';
        html += '<div class="share-url-box">';
        html += '<input type="text" id="share_url_input" class="form-control share-url-input" value="' + shareUrl + '" readonly>';
        html += '<button class="btn btn-primary" onclick="copyShareUrl()"><i class="fa fa-copy"></i> 复制</button>';
        html += '</div>';
        html += '</div>';
        
        html += '<div class="share-section">';
        html += '<h4><i class="fa fa-lock"></i> 访问密码</h4>';
        html += '<div class="form-group">';
        html += '<div class="capsule-toggle ' + (data.share_need_pwd ? 'active' : '') + '" id="capsule_toggle">';
        html += '<div class="capsule-switch"></div>';
        html += '<span class="capsule-label">' + (data.share_need_pwd ? '已开启访问密码' : '未开启访问密码') + '</span>';
        html += '</div>';
        html += '<input type="hidden" id="share_need_pwd" value="' + (data.share_need_pwd ? '1' : '0') + '">';
        html += '</div>';
        html += '<div class="pwd-input-area" id="pwd_input_group" style="' + (data.share_need_pwd ? '' : 'display:none;') + '">';
        html += '<div class="pwd-input-header">';
        html += '<i class="fa fa-key"></i>';
        html += '<span>访问密码设置</span>';
        html += '</div>';
        html += '<div class="pwd-input-wrapper">';
        html += '<input type="password" id="share_pwd" class="form-control" placeholder="请输入访问密码" value="' + (data.share_pwd || '') + '">';
        html += '<button type="button" class="pwd-toggle-visible" onclick="togglePwdVisible()" title="显示/隐藏密码">';
        html += '<i class="fa fa-eye" id="pwd_eye_icon"></i>';
        html += '</button>';
        html += '</div>';
        html += '<div class="pwd-hint">';
        html += '<i class="fa fa-info-circle"></i>';
        html += '<span>访问者需要输入此密码才能查看文件夹内容</span>';
        html += '</div>';
        html += '</div>';
        html += '</div>';
        
        html += '<div class="share-section">';
        html += '<h4><i class="fa fa-bullhorn"></i> 公告栏</h4>';
        html += '<div class="form-group">';
        html += '<textarea id="share_notice" class="form-control share-notice-textarea" rows="6" placeholder="在此输入公告内容，支持HTML标签">' + escapeHtml(data.share_notice || '') + '</textarea>';
        html += '<p class="help-block">支持HTML标签，如 &lt;b&gt;加粗&lt;/b&gt;、&lt;i&gt;斜体&lt;/i&gt;、&lt;a href=\"...\"&gt;链接&lt;/a&gt; 等</p>';
        html += '</div>';
        html += '</div>';
        
        html += '<div class="share-section share-preview-section">';
        html += '<h4><i class="fa fa-eye"></i> 公告预览</h4>';
        html += '<div id="notice_preview" class="notice-preview-box">' + (data.share_notice || '<span class="text-muted">暂无公告内容</span>') + '</div>';
        html += '</div>';
        
        html += '</div></div>';
        
        var isMobile = window.innerWidth <= 768;
        layer.open({
            type: 1,
            title: '分享设置 - ' + data.name,
            area: isMobile ? ['90%', '80%'] : ['600px', 'auto'],
            maxHeight: isMobile ? '80vh' : '80vh',
            content: html,
            btn: ['保存设置', '取消'],
            btnAlign: isMobile ? 'c' : 'r',
            yes: function(index, layero) {
                var needPwd = parseInt($('#share_need_pwd').val()) || 0;
                var pwd = $('#share_pwd').val().trim();
                var notice = $('#share_notice').val();
                
                if(needPwd && pwd === '') {
                    layer.msg('已开启访问密码，请填写密码', {icon: 2});
                    return;
                }
                
                var saveIndex = layer.load(1);
                $.post('../ajax.php?act=set_share', {
                    folder_id: folderId,
                    share_need_pwd: needPwd,
                    share_pwd: pwd,
                    share_notice: notice
                }, function(saveRes) {
                    layer.close(saveIndex);
                    if(saveRes.code === 0) {
                        layer.msg('保存成功', {icon: 1, time: 1400}, function() {
                            layer.close(index);
                        });
                    } else {
                        layer.msg(saveRes.msg, {icon: 2});
                    }
                }, 'json');
            },
            success: function(layero, index) {
                $('#capsule_toggle').on('click', function() {
                    var $this = $(this);
                    var $hidden = $('#share_need_pwd');
                    var isActive = $this.hasClass('active');
                    
                    if(isActive) {
                        $this.removeClass('active');
                        $this.find('.capsule-label').text('未开启访问密码');
                        $hidden.val('0');
                        $('#pwd_input_group').slideUp(200);
                    } else {
                        $this.addClass('active');
                        $this.find('.capsule-label').text('已开启访问密码');
                        $hidden.val('1');
                        $('#pwd_input_group').slideDown(200);
                    }
                });
                
                $('#share_notice').on('input', function() {
                    var content = $(this).val();
                    if(content.trim() === '') {
                        $('#notice_preview').html('<span class="text-muted">暂无公告内容</span>');
                    } else {
                        $('#notice_preview').html(content);
                    }
                });
            }
        });
    }, 'json');
}

function copyShareUrl() {
    var input = document.getElementById('share_url_input');
    input.select();
    input.setSelectionRange(0, 99999);
    if(document.execCommand('copy')) {
        layer.msg('链接已复制到剪贴板', {icon: 1, time: 1500});
    } else {
        layer.msg('复制失败，请手动复制', {icon: 2, time: 1500});
    }
}

function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function togglePwdVisible() {
    var $input = $('#share_pwd');
    var $icon = $('#pwd_eye_icon');
    var currentType = $input.attr('type');
    
    if(currentType === 'password') {
        $input.attr('type', 'text');
        $icon.removeClass('fa-eye').addClass('fa-eye-slash');
    } else {
        $input.attr('type', 'password');
        $icon.removeClass('fa-eye-slash').addClass('fa-eye');
    }
}

function openTransferModal() {
    var isMobile = window.innerWidth <= 768;
    layer.open({
        type: 1,
        title: '转存文件/文件夹',
        area: isMobile ? ['90%', 'auto'] : ['500px', 'auto'],
        content: '<div class="transfer-modal-content">' +
            '<div class="transfer-input-group">' +
            '<label><i class="fa fa-link"></i> 请粘贴文件/文件夹直链或普通链接</label>' +
            '<input type="text" id="transfer_url" class="form-control transfer-url-input" placeholder="例如: https://example.com/file.php?hash=xxx 或 https://example.com/folder.php?key=xxx">' +
            '</div>' +
            '<div id="transfer_preview" class="transfer-preview"></div>' +
            '<div id="transfer_password_section" class="transfer-password-section">' +
            '<div class="transfer-password-header"><i class="fa fa-lock"></i> 该文件/文件夹已设置访问密码</div>' +
            '<input type="password" id="transfer_password" class="form-control" placeholder="请输入访问密码">' +
            '</div>' +
            '<div id="transfer_progress" class="transfer-progress">' +
            '<div class="transfer-progress-bar"><div id="transfer_progress_fill" class="transfer-progress-fill"></div></div>' +
            '<div id="transfer_progress_text" class="transfer-progress-text">准备中...</div>' +
            '</div>' +
            '</div>',
        btn: ['转存到网盘', '取消'],
        btnAlign: 'c',
        yes: function(index, layero) {
            var url = $('#transfer_url').val().trim();
            var password = $('#transfer_password').val().trim();
            
            if(!url) {
                layer.msg('请输入链接', {icon: 2});
                return;
            }
            
            performTransfer(url, password, index);
        },
        success: function(layero, index) {
            $('#transfer_url').on('input', function() {
                var url = $(this).val().trim();
                if(url.length > 10) {
                    previewTransfer(url);
                } else {
                    $('#transfer_preview').removeClass('show').html('');
                    $('#transfer_password_section').removeClass('show');
                }
            });
        }
    });
}

function previewTransfer(url) {
    var loadIndex = layer.load(1);
    
    $.post('../ajax.php?act=transfer_preview', {url: url}, function(res) {
        layer.close(loadIndex);
        
        if(res.code === 0) {
            var iconClass = res.type === 'folder' ? 'folder' : 'file';
            var icon = res.type === 'folder' ? 'fa-folder' : 'fa-file';
            var html = '<div class="transfer-preview-header"><i class="fa fa-info-circle"></i> 待转存内容</div>' +
                '<div class="transfer-item-info">' +
                '<div class="transfer-item-icon ' + iconClass + '"><i class="fa ' + icon + '"></i></div>' +
                '<div class="transfer-item-details">' +
                '<div class="transfer-item-name">' + escapeHtml(res.name) + '</div>' +
                '<div class="transfer-item-meta">';
            
            if(res.type === 'file') {
                html += formatSize(res.size);
            } else {
                html += '文件夹';
                if(res.folder_count) html += ' · ' + res.folder_count + ' 个子文件夹';
                if(res.file_count) html += ' · ' + res.file_count + ' 个文件';
            }
            
            html += '</div></div></div>';
            
            $('#transfer_preview').html(html).addClass('show');
            
            if(res.need_password) {
                $('#transfer_password_section').addClass('show');
            } else {
                $('#transfer_password_section').removeClass('show');
            }
        } else {
            layer.msg(res.msg, {icon: 2});
            $('#transfer_preview').removeClass('show').html('');
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        layer.msg('预览失败，请检查链接是否正确', {icon: 2});
    });
}

function performTransfer(url, password, layerIndex) {
    var loadIndex = layer.load(1, {shade: [0.3, '#000']});
    $('#transfer_progress').addClass('show');
    $('#transfer_progress_fill').css('width', '10%');
    $('#transfer_progress_text').text('正在转存...');
    
    $.post('../ajax.php?act=transfer', {
        url: url,
        password: password,
        target_folder: currentFolderId,
        csrf_token: $('#csrf_token').val()
    }, function(res) {
        layer.close(loadIndex);
        $('#transfer_progress').removeClass('show');
        
        if(res.code === 0) {
            var successCount = res.success_count || 1;
            var failCount = res.fail_count || 0;
            var msg = successCount > 0 ? '成功转存 ' + successCount + ' 个项目' : '';
            if(failCount > 0) msg += (msg ? '，失败 ' + failCount + ' 个' : '失败 ' + failCount + ' 个');
            
            layer.msg(msg, {icon: 1, time: 1400}, function() {
                layer.close(layerIndex);
                loadFolder(currentFolderId);
            });
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        $('#transfer_progress').removeClass('show');
        layer.msg('转存失败，请检查链接或密码是否正确', {icon: 2});
    });
}
</script>
<?php include SYSTEM_ROOT.'footer.php';?>

