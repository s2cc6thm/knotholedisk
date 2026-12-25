<?php
include("./includes/common.php");

$hash = isset($_GET['hash']) ? trim($_GET['hash']) : '';
if ($hash === '') {
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-play-circle-o',
        'title' => '播放地址无效',
        'message' => '缺少有效的文件标识，无法加载播放器。',
        'compact' => true,
        'actions' => [],
    ]);
}
$pwd = isset($_GET['pwd']) ? $_GET['pwd'] : null;
$row = $DB->getRow("SELECT * FROM pre_file WHERE hash=:hash AND lifecycle_status='active'", [':hash'=>$hash]);
if(!$row){
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在或已被删除',
        'message' => '该媒体文件已被移除或链接已失效。',
        'compact' => true,
        'actions' => [],
    ]);
}
if($row['block']!=0){
    render_status_page([
        'code' => 403,
        'badge' => '403',
        'tone' => 'danger',
        'icon' => 'fa-ban',
        'title' => '文件已被屏蔽',
        'message' => '该媒体文件已被管理员冻结，无法播放。',
        'compact' => true,
        'actions' => [],
    ]);
}
$is_owner = $islogin2 && intval($uid) === intval($row['uid']);
if (!file_share_access_allowed($row, $is_owner, 'direct')) {
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '直链已关闭或已失效',
        'message' => '文件所有者已关闭该外链访问权限。',
        'compact' => true,
        'actions' => [],
    ]);
}
if (file_payment_is_required($row) && !file_payment_has_access($row, $uid)) { header('Location: file_pay.php?hash='.rawurlencode($row['hash'])); exit; }
$name = $row['name'];
$type = $row['type'];
$v = isset($row['lasttime']) ? strtotime($row['lasttime']) : time();
$viewurl_all = $siteurl.'view.php?hash='.$row['hash'].'.'.$type.'&v='.$v;
if(!empty($pwd)) $viewurl_all .= '&pwd='.rawurlencode($pwd);

$view_type = get_view_type($type);

if($view_type == 'audio'){
    $title = '音乐播放器 - '.$conf['title'];
}elseif($view_type == 'video'){
    $title = '视频播放器 - '.$conf['title'];
}else{
    render_status_page([
        'code' => 415,
        'badge' => '415',
        'tone' => 'warning',
        'icon' => 'fa-play-circle-o',
        'title' => '不支持在线播放',
        'message' => '当前文件格式不支持音视频播放器预览。',
        'compact' => true,
        'actions' => [],
    ]);
}

@header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="zh-cn">
<head>
  <meta charset="utf-8"/>
  <meta name="renderer" content="webkit">
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <title><?php echo htmlspecialchars((string)$title, ENT_QUOTES, 'UTF-8'); ?></title>
  <link rel="stylesheet" href="https://s4.zstatic.net/ajax/libs/aplayer/1.10.1/APlayer.min.css">
  <link href="./assets/css/ckplayer.css" rel="stylesheet">
  <script src="https://s4.zstatic.net/ajax/libs/jquery/2.1.4/jquery.min.js"></script>
<style type="text/css">
body{margin:0;}
</style>
</head>
<body>
<div id="preview" align="center">
<?php
if($view_type == 'audio'){
  echo '<div id="aplayer"></div>';
}elseif($view_type == 'video'){
  echo '<div class="videoplayer" style="width:100%"></div>';
}else{
  exit;
}
?>
</div>
<?php if($view_type == 'audio'){?>
<script type="text/javascript" src="https://s4.zstatic.net/ajax/libs/aplayer/1.10.1/APlayer.min.js"></script>
<script type="text/javascript">
var ap = new APlayer({
  container: document.getElementById('aplayer'),
  loop: 'none',
  theme: '#b2dae6',
  audio: [{
      title: <?php echo json_encode((string)$name, JSON_UNESCAPED_UNICODE); ?>,
      author: 'none',
      url: <?php echo json_encode((string)$viewurl_all, JSON_UNESCAPED_UNICODE); ?>,
      cover: './assets/img/music.png',
  }]
});
</script>
<?php }elseif($view_type == 'video'){?>
<script type="text/javascript" src="./assets/js/ckplayer.min.js"></script>
<?php $plug = ''; ?>
<?php if($type=='m3u8'){$plug='hls.js';?><script src="https://s4.zstatic.net/ajax/libs/hls.js/1.2.4/hls.min.js"></script><?php }?>
<?php if($type=='flv'||$type=='f4v'){$plug='flv.js';?><script src="https://s4.zstatic.net/ajax/libs/flv.js/1.6.2/flv.min.js"></script><?php }?>
<script type="text/javascript">
  $(".videoplayer").height($(window).height());
  var videoObject = {
    container: '.videoplayer',
    plug: <?php echo json_encode($plug); ?>,
    video: <?php echo json_encode((string)$viewurl_all, JSON_UNESCAPED_UNICODE); ?>,
    webFull:true,
  };
  var player=new ckplayer(videoObject);
</script>
<?php }?>
</body>
</html>
