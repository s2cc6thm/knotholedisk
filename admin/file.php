<?php

include("../includes/common.php");
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
if($islogin!=1){
    if($isAjax){ exit(json_encode(['code'=>-1,'msg'=>'请先登录'])); }
    exit("<script>window.location.href='./login.php';</script>");
}
if(empty($_SESSION['admin_file_csrf'])) $_SESSION['admin_file_csrf']=bin2hex(random_bytes(32));
$adminFileCsrf=$_SESSION['admin_file_csrf'];
$title='文件管理';
if($isAjax && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['do'])){
    if(!hash_equals($adminFileCsrf,(string)($_POST['csrf_token']??''))) exit(json_encode(['code'=>-1,'msg'=>'请求已失效，请刷新页面后重试']));
    $do=(string)$_POST['do'];
    $ids=isset($_POST['ids']) ? (array)$_POST['ids'] : (isset($_POST['hash']) ? [(string)$_POST['hash']] : []);
    $hashes=[];
    foreach($ids as $hash){ $hash=strtolower(trim((string)$hash)); if(preg_match('/^[a-f0-9]{32}$/',$hash)) $hashes[$hash]=true; }
    if(!$hashes) exit(json_encode(['code'=>-1,'msg'=>'未选择有效文件']));
    foreach(array_keys($hashes) as $hash){
        if($do==='del'){
            $rows=$DB->getAll("SELECT id,uid,size,hash FROM pre_file WHERE hash=:hash",[':hash'=>$hash]) ?: [];
            foreach($rows as $row){
                if($DB->exec("DELETE FROM pre_file WHERE id=:id",[':id'=>intval($row['id'])])!==false && intval($row['uid'])>0){
                    $DB->exec("UPDATE pre_user SET storage_used=GREATEST(0,storage_used-:size) WHERE uid=:uid",[':size'=>intval($row['size']),':uid'=>intval($row['uid'])]);
                    business_log_event('file',intval($row['id']),'file.deleted_by_admin',['hash'=>$hash],'admin',0);
                }
            }
            blob_delete_physical_if_unreferenced($hash);
        }elseif($do==='ban' || $do==='unban'){
            $DB->exec("UPDATE pre_file SET block=:block WHERE hash=:hash",[':block'=>$do==='ban'?1:0,':hash'=>$hash]);
        }else exit(json_encode(['code'=>-1,'msg'=>'无效操作']));
    }
    exit(json_encode(['code'=>0,'msg'=>$do==='del'?'删除成功':($do==='ban'?'屏蔽成功':'解除屏蔽成功')]));
}include './head.php';

function display_zt($zt){
	if($zt=='0')return '<span class="status-badge normal">正常</span>';
	else return '<span class="status-badge banned">已屏蔽</span>';
}


$kw = isset($_GET['kw']) ? trim($_GET['kw']) : '';
$block = isset($_GET['block']) ? intval($_GET['block']) : -1;
$uid = isset($_GET['uid']) ? intval($_GET['uid']) : 0;
$isUserView = $uid > 0;
$folderId = $isUserView && isset($_GET['folder_id']) ? max(0, intval($_GET['folder_id'])) : 0;
$folderPath = [];
if ($isUserView && $folderId > 0) {
    $cur = $folderId;
    $guard = 0;
    while ($cur > 0 && $guard < 100) {
        $fr = $DB->getRow("SELECT folder_id,parent_id,name FROM pre_folder WHERE folder_id=:id AND uid=:uid LIMIT 1", [':id' => $cur, ':uid' => $uid]);
        if (!$fr) break;
        array_unshift($folderPath, $fr);
        $cur = intval($fr['parent_id']);
        $guard++;
    }
    if (!$folderPath) $folderId = 0;
}
$viewUser = null;
if ($isUserView) {
    $viewUser = $DB->getRow("SELECT uid,username,nickname,email FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $uid]);
}
$folders = [];
if ($isUserView) {
    if ($kw !== '') {
        $folders = $DB->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND name LIKE :kw ORDER BY sort ASC, name ASC", [':uid' => $uid, ':kw' => '%' . $kw . '%']) ?: [];
    } else {
        $folders = $DB->getAll("SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:pid ORDER BY sort ASC, name ASC", [':uid' => $uid, ':pid' => $folderId]) ?: [];
    }
}

$where=["lifecycle_status='active'"];$queryParams=[];
if($kw!==''){
    $where[]='(name LIKE :kw OR hash=:exact_hash)';
    $queryParams[':kw']='%'.$kw.'%';$queryParams[':exact_hash']=$kw;
}
if($block>=0){$where[]='block=:block';$queryParams[':block']=$block;}
if($uid>0){
    $where[]='uid=:uid';$queryParams[':uid']=$uid;
    if($kw===''){
        $where[]='folder_id=:folder_id';$queryParams[':folder_id']=$folderId;
    }
}
$whereSql=implode(' AND ',$where);
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$pagesize = 20;
$total = intval($DB->getColumn("SELECT count(*) FROM pre_file WHERE $whereSql",$queryParams));
$pages = ceil($total / $pagesize);
$page = max(1, min($page, max(1,$pages)));
$offset = ($page - 1) * $pagesize;
$rs = $DB->query("SELECT * FROM pre_file WHERE $whereSql ORDER BY addtime DESC LIMIT $offset,$pagesize",$queryParams);
$pageQueryBase = 'kw=' . urlencode($kw) . '&block=' . $block . '&uid=' . $uid . ($isUserView ? '&folder_id=' . $folderId : '');
$statScope = $uid > 0 ? "lifecycle_status='active' AND uid=" . intval($uid) : "lifecycle_status='active'";

function getFileIconClass($filename){
	$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
	$imageExts = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg'];
	$videoExts = ['mp4', 'avi', 'mkv', 'mov', 'wmv', 'flv', 'webm'];
	$audioExts = ['mp3', 'wav', 'flac', 'aac', 'ogg', 'wma'];
	$docExts = ['doc', 'docx', 'pdf', 'txt', 'xls', 'xlsx', 'ppt', 'pptx'];
	$archiveExts = ['zip', 'rar', '7z', 'tar', 'gz'];
	$codeExts = ['php', 'js', 'css', 'html', 'py', 'java', 'c', 'cpp', 'json', 'xml'];
	
	if(in_array($ext, $imageExts)) return 'image';
	if(in_array($ext, $videoExts)) return 'video';
	if(in_array($ext, $audioExts)) return 'audio';
	if(in_array($ext, $docExts)) return 'document';
	if(in_array($ext, $archiveExts)) return 'archive';
	if(in_array($ext, $codeExts)) return 'code';
	return '';
}

function getFileIcon($filename){
	$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
	$imageExts = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg'];
	$videoExts = ['mp4', 'avi', 'mkv', 'mov', 'wmv', 'flv', 'webm'];
	$audioExts = ['mp3', 'wav', 'flac', 'aac', 'ogg', 'wma'];
	$docExts = ['doc', 'docx', 'pdf', 'txt', 'xls', 'xlsx', 'ppt', 'pptx'];
	$archiveExts = ['zip', 'rar', '7z', 'tar', 'gz'];
	$codeExts = ['php', 'js', 'css', 'html', 'py', 'java', 'c', 'cpp', 'json', 'xml'];
	
	if(in_array($ext, $imageExts)) return 'fa-file-image-o';
	if(in_array($ext, $videoExts)) return 'fa-file-video-o';
	if(in_array($ext, $audioExts)) return 'fa-file-audio-o';
	if(in_array($ext, $docExts)) return 'fa-file-text-o';
	if(in_array($ext, $archiveExts)) return 'fa-file-archive-o';
	if(in_array($ext, $codeExts)) return 'fa-file-code-o';
	return 'fa-file-o';
}


function formatBytes($bytes){
	if($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
	if($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
	if($bytes >= 1024) return round($bytes / 1024, 2) . ' KB';
	return $bytes . ' B';
}
?>
<div class="container">
    
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-folder-open"></i></div>
            <h1>文件管理</h1>
        </div>
    </div>

    <?php if ($isUserView): ?>
    <div class="user-files-nav" style="display:flex;align-items:center;flex-wrap:wrap;gap:8px;padding:12px 18px;margin-bottom:16px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;">
        <span style="font-weight:600;color:#374151;"><i class="fa fa-user"></i> 用户文件：<?php echo htmlspecialchars((string)($viewUser['username'] ?? ('UID ' . $uid))); ?> (UID: <?php echo $uid; ?>)</span>
        <a href="file.php?uid=<?php echo $uid; ?>&folder_id=0" style="color:#0f766e;">根目录</a>
        <?php foreach ($folderPath as $fp): ?>
        <span style="color:#9ca3af;">/</span>
        <a href="file.php?uid=<?php echo $uid; ?>&folder_id=<?php echo intval($fp['folder_id']); ?>" style="color:#0f766e;"><?php echo htmlspecialchars((string)$fp['name']); ?></a>
        <?php endforeach; ?>
        <a href="user.php" style="margin-left:auto;color:#6b7280;"><i class="fa fa-arrow-left"></i> 返回用户列表</a>
    </div>
    <?php endif; ?>

    
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon blue">
                    <i class="fa fa-files-o"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo $DB->getColumn("SELECT count(*) FROM pre_file WHERE $statScope"); ?></div>
                    <div class="stat-label">文件总数</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon green">
                    <i class="fa fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo $DB->getColumn("SELECT count(*) FROM pre_file WHERE $statScope AND block=0"); ?></div>
                    <div class="stat-label">正常文件</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon red">
                    <i class="fa fa-ban"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo $DB->getColumn("SELECT count(*) FROM pre_file WHERE $statScope AND block=1"); ?></div>
                    <div class="stat-label">已屏蔽</div>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-header">
                <div class="stat-icon orange">
                    <i class="fa fa-hdd-o"></i>
                </div>
                <div class="stat-info">
                    <div class="stat-num"><?php echo formatBytes($DB->getColumn("SELECT sum(size) FROM pre_file WHERE $statScope") ?: 0); ?></div>
                    <div class="stat-label">总存储量</div>
                </div>
            </div>
        </div>
    </div>

    
    <div class="filter-section">
        <form class="filter-form" method="get" action="">
            <div class="filter-group">
                <label>关键词搜索</label>
                <input type="text" class="form-control" name="kw" value="<?php echo htmlspecialchars($kw); ?>" placeholder="文件名或文件Hash">
            </div>
            <div class="filter-group">
                <label>文件状态</label>
                <select class="form-control" name="block">
                    <option value="-1">全部状态</option>
                    <option value="0" <?php echo $block===0?'selected':''; ?>>正常</option>
                    <option value="1" <?php echo $block===1?'selected':''; ?>>已屏蔽</option>
                </select>
            </div>
            <div class="filter-group">
                <label>用户ID</label>
                <input type="number" class="form-control" name="uid" value="<?php echo $uid; ?>" placeholder="输入用户ID">
                <?php if ($isUserView): ?><input type="hidden" name="folder_id" value="<?php echo $folderId; ?>"><?php endif; ?>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> 搜索</button>
                <a href="<?php echo $isUserView ? './file.php?uid=' . $uid : './file.php'; ?>" class="btn btn-secondary"><i class="fa fa-refresh"></i> 重置</a>
            </div>
        </form>
    </div>

    
    <div class="toolbar-section">
        <div class="batch-actions">
            <button type="button" class="btn-batch delete" onclick="batchAction('del')"><i class="fa fa-trash"></i> 批量删除</button>
            <button type="button" class="btn-batch ban" onclick="batchAction('ban')"><i class="fa fa-ban"></i> 批量屏蔽</button>
            <button type="button" class="btn-batch unban" onclick="batchAction('unban')"><i class="fa fa-check"></i> 批量解除</button>
        </div>
        <div class="selected-count">已选择 <span id="selectedCount">0</span> 项</div>
    </div>

    
    <div class="table-section">
        <div class="table-container">
            <table class="data-table" id="fileTable">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="selectAll"></th>
                        <th>ID</th>
                        <th>文件信息</th>
                        <th>文件大小</th>
                        <th>上传时间</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rowCount = count($folders); ?>
                    <?php foreach($folders as $folder): $rowCount++; ?>
                    <tr class="folder-row">
                        <td></td>
                        <td class="col-id">F<?php echo intval($folder['folder_id']); ?></td>
                        <td class="col-name">
                            <div class="file-info">
                                <div class="file-icon"><i class="fa fa-folder" style="color:#f0ad4e;"></i></div>
                                <div class="file-details">
                                    <div class="file-name" title="<?php echo htmlspecialchars((string)$folder['name']); ?>">
                                        <a href="file.php?uid=<?php echo $uid; ?>&folder_id=<?php echo intval($folder['folder_id']); ?>"><?php echo htmlspecialchars((string)$folder['name']); ?></a>
                                    </div>
                                    <div class="file-meta"><span><i class="fa fa-folder-open"></i> 文件夹</span></div>
                                </div>
                            </div>
                        </td>
                        <td class="col-size">—</td>
                        <td class="col-date"><div class="primary"><?php echo htmlspecialchars((string)$folder['updated_at']); ?></div></td>
                        <td class="col-status"><span class="status-badge normal">文件夹</span></td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="file.php?uid=<?php echo $uid; ?>&folder_id=<?php echo intval($folder['folder_id']); ?>" class="btn-action view" title="打开文件夹"><i class="fa fa-folder-open"></i></a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php while($row = $rs->fetch()): $rowCount++; ?>
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="<?php echo $row['hash']; ?>"></td>
                        <td class="col-id"><?php echo $row['id']; ?></td>
                        <td class="col-name">
                            <div class="file-info">
                                <div class="file-icon <?php echo getFileIconClass($row['name']); ?>">
                                    <i class="fa <?php echo getFileIcon($row['name']); ?>"></i>
                                </div>
                                <div class="file-details">
                                    <div class="file-name" title="<?php echo htmlspecialchars($row['name']); ?>">
                                        <a href="<?php echo 'view.php?hash='.urlencode($row['hash'].'.'.($row['type']?$row['type']:'file')); ?>" target="_blank">
                                            <?php echo htmlspecialchars($row['name']); ?>
                                        </a>
                                    </div>
                                    <div class="file-meta">
                                        <span><i class="fa fa-user"></i> UID: <?php echo $row['uid']; ?></span>
                                        <span><i class="fa fa-link"></i> <?php echo $row['hash']; ?></span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="col-size"><?php echo formatBytes($row['size']); ?></td>
                        <td class="col-date">
                            <div class="primary"><?php echo $row['addtime']; ?></div>
                            <div class="secondary"><?php echo $row['ip']; ?></div>
                        </td>
                        <td class="col-status"><?php echo display_zt($row['block']); ?></td>
                        <td class="col-actions">
                            <div class="action-group">
                                <a href="<?php echo 'view.php?hash='.urlencode($row['hash'].'.'.($row['type']?$row['type']:'file')); ?>" target="_blank" class="btn-action view" title="查看"><i class="fa fa-eye"></i></a>
                                <?php if($row['block']==0): ?>
                                <button type="button" class="btn-action disable" onclick="banFile('<?php echo $row['hash']; ?>')" title="屏蔽"><i class="fa fa-ban"></i></button>
                                <?php else: ?>
                                <button type="button" class="btn-action enable" onclick="unbanFile('<?php echo $row['hash']; ?>')" title="解除屏蔽"><i class="fa fa-check"></i></button>
                                <?php endif; ?>
                                <button type="button" class="btn-action delete" onclick="delFile('<?php echo $row['hash']; ?>')" title="删除"><i class="fa fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if($rowCount === 0): ?>
                    <tr class="empty-row">
                        <td colspan="7">
                            <div class="empty-state">
                                <div class="empty-state-icon"><i class="fa fa-folder-open-o"></i></div>
                                <h3>还没有文件</h3>
                                <p>用户上传的文件会显示在这里</p>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        
        <div class="pagination-wrapper">
            <div class="pagination-info">共 <?php echo $total; ?> 条记录，第 <?php echo $page; ?>/<?php echo max(1, $pages); ?> 页</div>
            <ul class="pagination">
                <?php if($page>1): ?>
                <li><a href="?page=<?php echo $page-1; ?>&<?php echo $pageQueryBase; ?>" title="上一页" aria-label="上一页"><i class="fa fa-angle-left"></i></a></li>
                <?php else: ?>
                <li class="disabled"><span><i class="fa fa-angle-left"></i></span></li>
                <?php endif; ?>
                
                <?php
                $start = max(1, $page-2);
                $end = min($pages, $page+2);
                for($i=$start; $i<=$end; $i++):
                ?>
                <?php if($i==$page): ?>
                <li class="active"><span><?php echo $i; ?></span></li>
                <?php else: ?>
                <li><a href="?page=<?php echo $i; ?>&<?php echo $pageQueryBase; ?>"><?php echo $i; ?></a></li>
                <?php endif; ?>
                <?php endfor; ?>
                
                <?php if($page<$pages): ?>
                <li><a href="?page=<?php echo $page+1; ?>&<?php echo $pageQueryBase; ?>" title="下一页" aria-label="下一页"><i class="fa fa-angle-right"></i></a></li>
                <?php else: ?>
                <li class="disabled"><span><i class="fa fa-angle-right"></i></span></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>

<script>
const adminFileCsrf = <?php echo json_encode($adminFileCsrf); ?>;

document.getElementById('selectAll').addEventListener('change', function() {
    var checkboxes = document.querySelectorAll('input[name="ids[]"]');
    checkboxes.forEach(function(cb) {
        cb.checked = this.checked;
    }, this);
    updateSelectedCount();
});


document.querySelectorAll('input[name="ids[]"]').forEach(function(cb) {
    cb.addEventListener('change', updateSelectedCount);
});


function updateSelectedCount() {
    var count = document.querySelectorAll('input[name="ids[]"]:checked').length;
    document.getElementById('selectedCount').textContent = count;
}


function getSelectedIds() {
    var ids = [];
    document.querySelectorAll('input[name="ids[]"]:checked').forEach(function(cb) {
        ids.push(cb.value);
    });
    return ids;
}


function batchAction(action) {
    var ids = getSelectedIds();
    if(ids.length === 0) {
        alert('请选择要操作的文件');
        return;
    }

    var msg = '';
    if(action === 'del') msg = '确定要删除选中的 ' + ids.length + ' 个文件吗？';
    else if(action === 'ban') msg = '确定要屏蔽选中的 ' + ids.length + ' 个文件吗？';
    else if(action === 'unban') msg = '确定要解除屏蔽选中的 ' + ids.length + ' 个文件吗？';

    if(!confirm(msg)) return;

    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {ids: ids, do: action, csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '操作失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function delFile(hash) {
    if(!confirm('确定要删除该文件吗？')) return;
    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {hash: hash, do: 'del', csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '删除失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function banFile(hash) {
    if(!confirm('确定要屏蔽该文件吗？')) return;
    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {hash: hash, do: 'ban', csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '屏蔽失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}


function unbanFile(hash) {
    if(!confirm('确定要解除屏蔽该文件吗？')) return;
    $.ajax({
        url: './file.php',
        type: 'POST',
        data: {hash: hash, do: 'unban', csrf_token: adminFileCsrf},
        dataType: 'json',
        success: function(data) {
            if(data.code === 0) {
                alert(data.msg);
                window.location.reload();
            } else {
                alert(data.msg || '解除屏蔽失败');
            }
        },
        error: function(xhr, status, error) {
            alert('请求失败：' + error);
        }
    });
}
</script>

</body>
</html>
