<?php
$nosession=true;
$nosecu=true;
include("../includes/common.php");
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");

$hash = isset($_GET['hash']) ? trim((string) $_GET['hash']) : '';
if ($hash === '') {
    $url = '';
    if (!empty($_SERVER['PATH_INFO'])) {
        $urlarr = explode('/', $_SERVER['PATH_INFO']);
        $url = $urlarr[count($urlarr) - 1];
    } elseif (!empty($_SERVER['REQUEST_URI'])) {
        $requestUri = explode('?', $_SERVER['REQUEST_URI'])[0];
        if (preg_match('#/down\.php/(.+)$#', $requestUri, $matches)) {
            $url = $matches[1];
        }
    }
    $extension = explode('&', $url);
    $hash = $extension[0];
}
if (strpos($hash, '.') !== false) {
    $hash = substr($hash, 0, strpos($hash, '.'));
}

$row = $DB->getRow("SELECT * FROM `pre_file` WHERE `hash`=:hash limit 1", [':hash'=>$hash]);
if(!$row){
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在',
        'message' => '未找到对应的文件记录，可能已被删除。',
        'actions' => [
            ['label' => '返回后台', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
        ],
    ]);
}

if($stor->exists($hash))
{
    $DB->exec("UPDATE `pre_file` SET `lasttime`=NOW(),`count`=`count`+1 WHERE `id`=:id", [':id'=>intval($row['id'])]);
    
    file_output($hash, $row['type'], $row['size'], $row['name'], false, true);
}
else{
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '源文件不存在',
        'message' => '存储空间中未找到该文件实体，可能已被清理。',
        'actions' => [
            ['label' => '返回后台', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
        ],
    ]);
}