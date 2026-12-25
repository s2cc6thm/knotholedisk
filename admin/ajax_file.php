<?php
include("../includes/common.php");
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");
$act = isset($_POST['act']) ? (string) $_POST['act'] : (isset($_GET['act']) ? (string) $_GET['act'] : null);

if(!checkRefererHost())exit('{"code":403}');

@header('Content-Type: application/json; charset=UTF-8');

function admin_ajax_file_json(int $code, string $msg, array $extra = [], int $httpStatus = 200): void {
	http_response_code($httpStatus);
	header('Content-Type: application/json; charset=UTF-8');
	exit(json_encode(array_merge(['code' => $code, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE));
}

function admin_ajax_file_require_csrf(): void {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		admin_ajax_file_json(-1, '请求方法无效', [], 405);
	}
	if (!isset($_POST['csrf_token']) || !hash_equals(csrf_token(), (string) $_POST['csrf_token'])) {
		admin_ajax_file_json(-1, '请求已失效，请刷新页面后重试', [], 403);
	}
}

function admin_ajax_file_delete_rows(array $ids): int {
	global $DB;
	$ids = array_values(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; }));
	if (!$ids) {
		return 0;
	}
	$rows = [];
	foreach ($ids as $id) {
		$row = $DB->getRow("SELECT id, hash, size, uid FROM pre_file WHERE id = :id LIMIT 1", [':id' => $id]);
		if ($row) {
			$rows[] = $row;
		}
	}
	if (!$rows) {
		return 0;
	}
	$deleted = 0;
	foreach ($rows as $row) {
		if ($DB->exec("DELETE FROM pre_file WHERE id = :id", [':id' => intval($row['id'])]) === false) {
			continue;
		}
		$deleted++;
		blob_delete_physical_if_unreferenced($row['hash']);
		if (intval($row['uid']) > 0) {
			$DB->exec(
				"UPDATE pre_user SET storage_used = storage_used - :size WHERE uid = :uid AND storage_used >= :size",
				[':size' => intval($row['size']), ':uid' => intval($row['uid'])]
			);
		}
	}
	return $deleted;
}

switch($act){
case 'fileList':
	$where = '1=1';
	$bind = [];
	if(isset($_POST['uid']) && $_POST['uid'] !== '') {
		$where .= " AND `uid` = :uid";
		$bind[':uid'] = intval($_POST['uid']);
	}
	if(isset($_POST['dstatus']) && intval($_POST['dstatus']) > -1) {
		$where .= " AND `block` = :dstatus";
		$bind[':dstatus'] = intval($_POST['dstatus']);
	}
	if(isset($_POST['kw']) && trim((string) $_POST['kw']) !== '') {
		$type = intval($_POST['type'] ?? 0);
		$kw = trim((string) $_POST['kw']);
		if($type === 1){
			$where .= " AND `name` LIKE :kw";
			$bind[':kw'] = '%' . $kw . '%';
		}elseif($type === 2){
			$where .= " AND `hash` = :kw";
			$bind[':kw'] = $kw;
		}elseif($type === 3){
			$where .= " AND `type` = :kw";
			$bind[':kw'] = $kw;
		}elseif($type === 4){
			$where .= " AND `ip` = :kw";
			$bind[':kw'] = $kw;
		}
	}
	$orderby = (isset($_POST['orderby']) && intval($_POST['orderby']) === 1) ? 'count DESC' : 'id DESC';
	$offset = max(0, intval($_POST['offset'] ?? 0));
	$limit = max(1, intval($_POST['limit'] ?? 20));
	$total = $DB->getColumn("SELECT count(*) FROM pre_file WHERE {$where}", $bind);
	$list = $DB->getAll("SELECT * FROM pre_file WHERE {$where} ORDER BY {$orderby} LIMIT {$offset},{$limit}", $bind);
	$list = is_array($list) ? $list : [];
	$list2 = [];
	foreach($list as $row){
		$row['icon'] = type_to_icon($row['type']);
		$row['view'] = is_view($row['type']);
		$row['view_type'] = get_view_type($row['type']);
		$row['size'] = size_format($row['size']);

		$row['fileurl'] = './down.php?hash='.$row['hash'];
		$row['viewurl'] = './view.php?hash='.$row['hash'].'.'.($row['type']?$row['type']:'file');
		$row['pageurl'] = '../file.php?hash='.$row['hash'];

		$list2[] = $row;
	}

	exit(json_encode(['total'=>$total, 'rows'=>$list2]));
break;
case 'setBlock':
	admin_ajax_file_require_csrf();
	$id = intval($_POST['id'] ?? 0);
	$status = intval($_POST['status'] ?? 0) === 1 ? 1 : 0;
	if($DB->exec("UPDATE pre_file SET `block`=:status WHERE id=:id", [':status'=>$status, ':id'=>$id]) !== false) {
		admin_ajax_file_json(0, '修改成功！');
	}
	admin_ajax_file_json(-1, '修改失败');
break;
case 'delFile':
	admin_ajax_file_require_csrf();
	$id = intval($_POST['id'] ?? 0);
	$row = $DB->getRow("SELECT id, hash, size, uid FROM pre_file WHERE id = :id LIMIT 1", [':id'=>$id]);
	if(!$row) {
		admin_ajax_file_json(-1, '当前文件不存在！');
	}
	if(admin_ajax_file_delete_rows([$id]) > 0) {
		admin_ajax_file_json(0, '删除文件成功！');
	}
	admin_ajax_file_json(-1, '删除文件失败');
break;
case 'operation':
	admin_ajax_file_require_csrf();
	$status = intval($_POST['status'] ?? 0);
	$checkbox = isset($_POST['checkbox']) && is_array($_POST['checkbox']) ? $_POST['checkbox'] : [];
	$ids = array_values(array_filter(array_map('intval', $checkbox), function ($id) { return $id > 0; }));
	if(!$ids) {
		admin_ajax_file_json(-1, '未选中文件');
	}
	if($status === 2) $opname = '解封';
	elseif($status === 1) $opname = '封禁';
	else $opname = '删除';
	$placeholders = implode(',', array_fill(0, count($ids), '?'));
	$affected = 0;
	if($status === 0){
		$affected = admin_ajax_file_delete_rows($ids);
	}elseif($status === 1){
		$affected = $DB->exec("UPDATE pre_file SET `block`=1 WHERE id IN ($placeholders)", $ids) !== false ? count($ids) : 0;
	}elseif($status === 2){
		$affected = $DB->exec("UPDATE pre_file SET `block`=0 WHERE id IN ($placeholders)", $ids) !== false ? count($ids) : 0;
	}else{
		admin_ajax_file_json(-1, '不支持的操作');
	}
	admin_ajax_file_json(0, '成功'.$opname.$affected.'个文件');
break;
case 'getFileInfo':
	$id = intval($_GET['id'] ?? 0);
	$row = $DB->getRow("SELECT * FROM pre_file WHERE id = :id LIMIT 1", [':id'=>$id]);
	if(!$row) {
		admin_ajax_file_json(-1, '当前文件不存在！');
	}
	$row['code'] = 0;
	$row['size2'] = size_format($row['size']);
	exit(json_encode($row));
break;
case 'saveFileInfo':
	admin_ajax_file_require_csrf();
	$id = intval($_POST['id'] ?? 0);
	$name = trim(htmlspecialchars((string) ($_POST['name'] ?? '')));
	$type = trim(htmlspecialchars((string) ($_POST['type'] ?? '')));
	$hide = intval($_POST['hide'] ?? 0);
	$ispwd = intval($_POST['ispwd'] ?? 0);
	$pwd = $ispwd == 1 ? trim(htmlspecialchars((string) ($_POST['pwd'] ?? ''))) : null;
	if(empty($name)) admin_ajax_file_json(-1, '文件名称不能为空');
	if($ispwd == 1 && !empty($pwd)){
		if (!preg_match('/^[a-zA-Z0-9]+$/', $pwd)) {
			admin_ajax_file_json(-1, '下载密码只能为字母和数字');
		}
	}
	$data = [':id'=>$id, ':name'=>$name, ':type'=>$type, ':hide'=>$hide, ':pwd'=>$pwd];
	$sql = "UPDATE `pre_file` SET `name`=:name,`type`=:type,`hide`=:hide,`pwd`=:pwd WHERE `id`=:id";
	if($DB->exec($sql, $data) !== false) admin_ajax_file_json(0, '修改文件信息成功！');
	admin_ajax_file_json(-1, '修改文件信息失败');
break;
default:
	admin_ajax_file_json(-4, 'No Act');
break;
}
