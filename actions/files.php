<?php
if (!defined('IN_CRONLITE') || !defined('AJAX_ACTION')) { http_response_code(404); exit; }

switch ($act) {
case 'toggle_hide':
    if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
    $id = intval($_POST['id']);
    
    $row = $DB->getRow("SELECT * FROM pre_file WHERE id=:id", [':id'=>$id]);
    if(!$row) exit('{"code":-1,"msg":"文件不存在"}');
    

    if (!\RainbowDrive\File\FileAccessPolicy::owns($row, (bool) $islogin2, intval($uid))) exit('{"code":-1,"msg":"无权限"}');
    
    if (file_payment_is_required($row)) exit(json_encode(['code'=>-1, 'msg'=>'付费文件默认为隐藏状态，取消付费后才能显示']));
    $new_hide = $row['hide'] == 1 ? 0 : 1;
    $DB->exec("UPDATE pre_file SET hide=:hide WHERE id=:id", [':hide'=>$new_hide, ':id'=>$id]);
    
    exit(json_encode(['code'=>0, 'msg'=>'操作成功', 'hide'=>$new_hide]));
break;

case 'sync_guest_ids':
    $ids = isset($_POST['ids']) ? $_POST['ids'] : [];
    if (!is_array($ids)) exit('{"code":-1, "msg":"Invalid data"}');
    

    if (!isset($_SESSION['fileids'])) $_SESSION['fileids'] = [];
    $newIds = [];
    foreach($ids as $id) {
        $id = intval($id);
        if ($id > 0) {
            if (!in_array($id, $_SESSION['fileids'])) {
                $_SESSION['fileids'][] = $id;
            }
            $newIds[] = $id;
        }
    }
    

    if (count($newIds) > 0) {
        add_guest_file_id($newIds);
    }
    
    exit(json_encode(['code'=>0, 'msg'=>'同步成功', 'count'=>count($newIds)]));
break;

case 'setFilePrice':
    if(!$islogin2) exit('{"code":-1,"msg":"请先登录"}');
    if(empty($_POST['csrf_token']) || $_POST['csrf_token'] != $_SESSION['csrf_token']) exit('{"code":-1,"msg":"请求已过期"}');
    $hash=trim($_POST['hash']??''); $price=round(floatval($_POST['price']??0),2);
    if(!preg_match('/^[0-9a-z]{32}$/i',$hash)) exit('{"code":-1,"msg":"文件参数错误"}');
    if($price<0 || $price>999999.99) exit('{"code":-1,"msg":"金额范围不合法"}');
    $file=$DB->getRow("SELECT id FROM pre_file WHERE hash=:hash AND uid=:uid LIMIT 1",[':hash'=>$hash,':uid'=>$uid]);
    if(!$file) exit('{"code":-1,"msg":"文件不存在或无权限"}');
    $enabled = $price > 0 ? 1 : 0;
    if($DB->exec("UPDATE pre_file SET pay_enabled=:enabled,pay_price=:price,hide=:hide WHERE id=:id",[':enabled'=>$enabled,':price'=>$price,':hide'=>$enabled,':id'=>$file['id']])===false) exit('{"code":-1,"msg":"保存失败"}');
    exit(json_encode(['code'=>0,'msg'=>$enabled?'已设置付费查看 ¥'.number_format($price,2).'，文件已自动隐藏':'已取消付费查看，文件已恢复显示','hide'=>$enabled]));
break;
case 'deleteFile':
	$hash = isset($_POST['hash'])?trim($_POST['hash']):exit('{"code":-1,"msg":"no hash"}');
	if(!$_POST['csrf_token'] || $_POST['csrf_token']!=$_SESSION['csrf_token'])exit('{"code":-1,"msg":"CSRF TOKEN ERROR"}');
	if(!preg_match('/^[0-9a-z]{32}$/i', $hash))exit('{"code":-1,"msg":"hash error"}');
	$row = $DB->getRow("SELECT * FROM `pre_file` WHERE `hash`=:hash", [':hash'=>$hash]);
	if(!$row)exit('{"code":-1,"msg":"文件不存在"}');
	if(!\RainbowDrive\File\FileAccessPolicy::owns($row, (bool) $islogin2, intval($uid)))exit('{"code":-1,"msg":"无权限"}');
	if($row['block']==1)exit('{"code":-1,"msg":"文件已被冻结，无法删除"}');
	if(!$islogin2 && !\RainbowDrive\File\FileAccessPolicy::guestOwnsRecent($row))exit('{"code":-1,"msg":"无法删除7天前的文件"}');
	$lifecycle = new \RainbowDrive\File\FileLifecycleService($DB);
	$deleted = ($islogin2 && intval($row['uid']) > 0)
		? $lifecycle->softDelete($row, intval($uid), 'user')
		: $lifecycle->hardDelete($row, $islogin2 ? 'user' : 'guest', $islogin2 ? intval($uid) : 0);
    if($deleted) exit('{"code":0,"msg":"删除文件成功！"}');
    else exit('{"code":-1,"msg":"删除文件失败['.$DB->error().']"}');
break;

}
