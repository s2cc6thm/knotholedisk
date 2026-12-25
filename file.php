<?php
include("./includes/common.php");

$title = '文件查看 - '.$conf['title'];
$is_file=true;

$hash = isset($_GET['hash'])?$_GET['hash']:exit("<script language='javascript'>window.location.href='./';</script>");
$row = $DB->getRow("SELECT * FROM pre_file WHERE hash=:hash AND lifecycle_status='active'", [':hash'=>$hash]);
if(!$row){
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'primary',
        'icon' => 'fa-file-o',
        'title' => '文件不存在或已被删除',
        'message' => '未找到对应的文件记录，链接可能已失效或文件已被移除。',
    ]);
}

if ($islogin2 && intval($row['uid']) === 0 && \RainbowDrive\File\FileAccessPolicy::canClaimGuestFile($row)) {
    $claimed = $DB->exec("UPDATE pre_file SET uid=:uid, guest_token=NULL WHERE id=:id AND uid=0", [':uid'=>$uid, ':id'=>$row['id']]);
    if ($claimed !== false) {
        (new \RainbowDrive\User\QuotaService($DB))->recalculateStorageUsed(intval($uid));
        $row['uid'] = $uid;
        $row['guest_token'] = null;
    }
}

$is_share_owner = \RainbowDrive\File\FileAccessPolicy::ownsRecent($row, (bool) $islogin2, intval($uid));
if (!file_share_access_allowed($row, $is_share_owner, 'direct')) {
    render_status_page([
        'code' => 404,
        'badge' => '404',
        'tone' => 'warning',
        'icon' => 'fa-chain-broken',
        'title' => '分享链接已关闭或已失效',
        'message' => '文件所有者已关闭该访问链接，或分享已超过有效期。',
    ]);
}
if (file_payment_is_required($row) && !file_payment_has_access($row, $uid)) {
    header('Location: file_pay.php?hash='.rawurlencode($row['hash']));
    exit;
}

$csrf_token = csrf_token();
$pageCss = ['file.css'];
include SYSTEM_ROOT.'header.php';

$userrow_owner = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid", [':uid'=>$row['uid']]);
$is_owner = ($islogin2 && $row['uid']==$uid);
$quota_owner = check_user_quota($userrow_owner, false, 'traffic');
$is_quota_exceeded_public = ($quota_owner['code'] !== 0);
$is_quota_exceeded = ($is_owner ? false : $is_quota_exceeded_public);

$name = $row['name'];
$type = $row['type'];
$safeName = htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8');

$downurl = 'down.php?hash='.$row['hash'];
$viewurl = 'view.php?hash='.$row['hash'].'.'.$type;

$v = isset($row['lasttime']) ? strtotime($row['lasttime']) : time();
$query = 'v='.$v;
$downurl_all = $siteurl.$downurl.'&'.$query;
$viewurl_all = $siteurl.$viewurl.'&'.$query;

$normalFlagOn = isset($row['normal_share_enabled']) && intval($row['normal_share_enabled']) === 1;
if($normalFlagOn && empty($row['share_key'])){
    $shareKey = substr(md5(uniqid((string)$row['uid'], true).mt_rand()), 0, 16);
    $DB->exec("UPDATE pre_file SET share_key=:k WHERE id=:fid", [':k'=>$shareKey, ':fid'=>$row['id']]);
    $row['share_key'] = $shareKey;
}
$shareLink = !empty($row['share_key']) ? $siteurl . 'share.php?key=' . $row['share_key'] : '';
$directShareEnabled = file_direct_share_is_enabled($row);
$normalShareEnabled = file_normal_share_is_enabled($row);
$thisurl = $normalShareEnabled ? $shareLink : $downurl_all;

$is_mine = $is_share_owner;

$view_type = get_view_type($type);

if($view_type == 'image'){
  $filetype = 1;
  $title = '图片查看器';
  $title_icon = 'fa-picture-o';
  $htmlcode = htmlspecialchars('<img src="'.$viewurl_all.'"/>');
  $ubbcode = '[img]'.$viewurl_all.'[/img]';
  $linktitle = '图片链接';
}elseif($view_type == 'audio'){
  $filetype = 2;
  $title = '音乐播放器';
  $title_icon = 'fa-music';
  $htmlcode = htmlspecialchars('<audio id="bgmMusic" src="'.$viewurl_all.'" autoplay="autoplay" loop="loop" preload="auto"></audio>');
  $htmlcode2 = htmlspecialchars('<iframe src="'.$siteurl.'player.php?hash='.$hash.'" width="407" scrolling="no" frameborder="0" height="70"></iframe>');
  $ubbcode = '[audio=X]'.$viewurl_all.'[/audio]';
  $linktitle = '音乐链接';
}elseif($view_type == 'video'){
  $filetype = 3;
  $title = '视频播放器';
  $title_icon = 'fa-video-camera';
  $htmlcode = htmlspecialchars('<video id="movies" src="'.$viewurl_all.'" autobuffer="true" controls="" width="100%"></video>');
  $htmlcode2 = htmlspecialchars('<iframe src="'.$siteurl.'player.php?hash='.$hash.'" width="800" height="500" scrolling="no" frameborder="0"></iframe>');
  $ubbcode = '[movie=320*180]'.$viewurl_all.'[/movie]';
  $linktitle = '视频链接';
}else{
  $filetype = 0;
  $title = '文件查看';
  $title_icon = 'fa-file-o';
  $htmlcode = htmlspecialchars('<a href="'.$downurl_all.'" target="_blank">'.$name.'</a>');
  $ubbcode = '[url='.$downurl_all.']'.$name.'[/url]';
  if($view_type == 'office'){
    $office_url = 'https://view.officeapps.live.com/op/view.aspx?src='.rawurlencode($downurl_all);
  }
}
?>
<?php
$is_owner = ($islogin2 && $row['uid']==$uid) || (!$islogin2 && ((isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) && strtotime($row['addtime'])>strtotime("-7 days"));
if($row['pwd']!=null && !$is_owner){
    $is_valid = false;
    $info = password_get_info($row['pwd']);
    $input_pwd = isset($_GET['pwd']) ? $_GET['pwd'] : '';
    if ($info['algo'] != 0) {
        if (password_verify($input_pwd, $row['pwd'])) {
            $is_valid = true;
        }
    } else {
        if ($row['pwd'] == $input_pwd) {
            $is_valid = true;
        }
    }

    if (!$is_valid) { ?>
  <div class="pwd-overlay">
    <div class="pwd-modal">
      <div class="icon"><i class="fa fa-lock"></i></div>
      <h3>请输入访问密码</h3>
      <form method="get" action="">
        <input type="hidden" name="hash" value="<?php echo htmlspecialchars((string)$row['hash'], ENT_QUOTES, 'UTF-8'); ?>">
        <input type="password" name="pwd" id="pwd-input" placeholder="请输入密码" autofocus required>
        <button type="submit" id="pwd-submit" class="cb-btn cb-btn-alt-primary">确认访问</button>
      </form>
      <div class="error-msg" id="pwd-error"></div>
    </div>
  </div>
  <script>
  $(function() {
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('pwd')) {
      $('#pwd-error').text('密码错误，请重试').show();
    }
  });
  </script>
<?php
  include SYSTEM_ROOT.'footer.php';
  exit;
    }
}
?>

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 30%; left: 80%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa <?php echo $title_icon; ?>"></i> <?php echo htmlspecialchars($title); ?></span>
            <h1 class="fv-hero-name"><?php echo $safeName; ?></h1>
            <div class="fv-hero-meta">
                <span class="fv-meta-tag is-size"><i class="fa fa-hdd-o"></i><?php echo size_format($row['size']); ?></span>
                <span class="fv-meta-tag is-type"><i class="fa fa-file-o"></i><?php echo strtoupper(htmlspecialchars((string)($type ?: 'file'))); ?></span>
                <span class="fv-meta-tag is-time"><i class="fa fa-clock-o"></i>上传于 <?php echo htmlspecialchars((string)$row['addtime']); ?></span>
            </div>
        </div>
        <div class="cb-page-hero-actions">
            <a href="./" class="cb-btn cb-btn-alt-secondary">
                <i class="fa fa-home cb-icon-muted"></i>
                <span>返回首页</span>
            </a>
            <?php if(!$is_quota_exceeded && !($filetype == 3 && $row['block'] != 0)): ?>
            <a href="<?php echo $downurl; ?>" class="cb-btn cb-btn-alt-primary">
                <i class="fa fa-download cb-icon-muted"></i>
                <span>下载文件</span>
            </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="cb-content">
    <div class="fv-layout">
        <div class="fv-main">
            <section class="cb-block">
                <div class="cb-block-body">
<?php
if($is_owner && $is_quota_exceeded_public){
  echo '<div class="quota-warning"><i class="fa fa-exclamation-triangle"></i><span>提示：您的配额已超出限制（'.htmlspecialchars((string)$quota_owner['msg']).'），其他用户暂时无法通过外链下载或预览此文件。</span></div>';
}
if($is_quota_exceeded){
  echo '<div class="quota-error">
  <i class="fa fa-exclamation-triangle"></i>
  <h4>'.$safeName.'</h4>
  <p>'.size_format($row['size']).'</p>
  <p>'.htmlspecialchars((string)$quota_owner['msg']).'，文件暂时无法预览或下载。</p>
</div>';
}elseif($filetype==1){
  echo '<div class="file-preview-area"><a href="'.$viewurl.'" title="点击查看原图"><img alt="'.$safeName.'" src="'.$viewurl.'"></a></div>';
}elseif($filetype==2){
  echo '<div id="aplayer"></div>';
}elseif($filetype==3 && $row['block']==0){
  echo '<div class="videoplayer fv-video-wrap"></div>';
}elseif($filetype==3){
  echo '<div class="file-preview-area">
  <div class="file-preview-icon"><i class="fa '.type_to_icon($type).'"></i></div>
  <div class="file-preview-name">'.$safeName.'</div>
  <p class="fv-pending-tip">视频文件需审核通过后才能在线播放和下载，请等待审核通过。</p>
</div>';
}else{
  echo '<div class="file-preview-area">
  <div class="file-preview-icon"><i class="fa '.type_to_icon($type).'"></i></div>
  <div class="file-preview-name">'.$safeName.'</div>
  <div class="file-preview-size">'.size_format($row['size']).'</div>
  '.($view_type=='office'?'<div class="file-preview-actions"><a href="'.$office_url.'" class="cb-btn cb-btn-alt-secondary" target="_blank"><i class="fa fa-eye cb-icon-muted"></i><span>在线预览</span></a></div>':'').'
</div>';
}
?>
                </div>
            </section>

            <section class="cb-block">
                <div class="file-tabs" role="tablist">
                    <button type="button" class="file-tab active" data-tab="link" role="tab"><i class="fa fa-link"></i><span>文件链接</span></button>
                    <button type="button" class="file-tab" data-tab="code" role="tab"><i class="fa fa-code"></i><span>代码调用</span></button>
                    <button type="button" class="file-tab" data-tab="info" role="tab"><i class="fa fa-info-circle"></i><span>文件详情</span></button>
                    <?php if($is_mine){?><button type="button" class="file-tab" data-tab="manager" role="tab"><i class="fa fa-sliders"></i><span>管理</span></button><?php }?>
                </div>

                <div class="cb-block-body">
                    <div class="tab-content-pane active" id="tab-link">
                        <?php if($is_quota_exceeded){ echo '<div class="quota-error"><i class="fa fa-exclamation-triangle"></i><p>'.htmlspecialchars((string)$quota_owner['msg']).'，外链分享已失效。</p></div>'; } elseif(!$directShareEnabled && !$normalShareEnabled){ ?>
                        <div class="link-share-empty<?php echo $is_mine ? ' is-clickable' : ''; ?>"<?php if($is_mine){ ?> role="button" tabindex="0" onclick="open_share_settings_from_link(<?php echo intval($row['id']); ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();open_share_settings_from_link(<?php echo intval($row['id']); ?>);}"<?php } ?>>
                            <div class="link-share-empty-icon"><i class="fa fa-share-alt"></i></div>
                            <p class="link-share-empty-title">该文件尚未被分享</p>
                            <p class="link-share-empty-desc"><?php echo $is_mine ? '开启文件直链或普通链接后，可在此处复制对应链接。' : '该文件暂无公开分享链接。'; ?></p>
                            <?php if($is_mine){ ?><span class="link-share-empty-action"><i class="fa fa-sliders"></i><span>设置分享</span></span><?php } ?>
                        </div>
                        <?php } else { ?>
                        <?php if($directShareEnabled){ ?>
                        <div class="link-input-group">
                            <label for="link1">文件直链</label>
                            <input type="text" id="link1" readonly value="<?php echo htmlspecialchars($downurl_all, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo htmlspecialchars($downurl_all, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php } ?>
                        <?php if($normalShareEnabled){ ?>
                        <div class="link-input-group">
                            <label for="link2">普通链接</label>
                            <input type="text" id="link2" readonly value="<?php echo htmlspecialchars($shareLink, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo htmlspecialchars($shareLink, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php } ?>
                        <?php } ?>
                    </div>

                    <div class="tab-content-pane" id="tab-code">
                        <?php if($is_quota_exceeded){ echo '<div class="quota-error"><i class="fa fa-exclamation-triangle"></i><p>'.htmlspecialchars((string)$quota_owner['msg']).'，代码调用已失效。</p></div>'; }else{ ?>
                        <div class="link-input-group <?php echo $filetype<2?'hide':'';?>">
                            <label for="code1">播放器代码</label>
                            <input type="text" id="code1" readonly value="<?php echo isset($htmlcode2) ? $htmlcode2 : ''; ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo isset($htmlcode2) ? $htmlcode2 : ''; ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <div class="link-input-group">
                            <label for="code2">HTML 代码</label>
                            <input type="text" id="code2" readonly value="<?php echo $htmlcode; ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo $htmlcode; ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <div class="link-input-group">
                            <label for="code3">UBB 代码</label>
                            <input type="text" id="code3" readonly value="<?php echo htmlspecialchars($ubbcode, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?php echo htmlspecialchars($ubbcode, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php } ?>
                    </div>

                    <div class="tab-content-pane" id="tab-info">
                        <div class="file-info-grid">
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-globe"></i> 上传者 IP</span>
                                <span class="value"><?php echo htmlspecialchars(preg_replace('/\d+$/','*',(string)$row['ip'])); ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-clock-o"></i> 上传时间</span>
                                <span class="value"><?php echo htmlspecialchars((string)$row['addtime']); ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-download"></i> 下载次数</span>
                                <span class="value"><?php echo intval($row['count']); ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-hdd-o"></i> 文件大小</span>
                                <span class="value"><?php echo size_format($row['size']).' ('.intval($row['size']).' 字节)'; ?></span>
                            </div>
                        </div>
                    </div>

                    <?php if($is_mine){?>
                    <div class="tab-content-pane" id="tab-manager">
                        <input type="hidden" id="hash" name="hash" value="<?php echo htmlspecialchars((string)$hash, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" id="csrf_token" name="csrf_token" value="<?php echo htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

                        <div class="manage-actions">
                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-edit"></i></div>
                                    <div class="manage-action-text">
                                        <h4>重命名</h4>
                                        <p>修改文件名称</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="rename_file(<?php echo intval($row['id']); ?>, '<?php echo htmlspecialchars((string)$row['name'], ENT_QUOTES); ?>')">改名</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-folder-open-o"></i></div>
                                    <div class="manage-action-text">
                                        <h4>移动到</h4>
                                        <p>移动文件到其他文件夹</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="move_file(<?php echo intval($row['id']); ?>)">移动</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-copy"></i></div>
                                    <div class="manage-action-text">
                                        <h4>复制到</h4>
                                        <p>复制文件到其他文件夹</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="copy_file(<?php echo intval($row['id']); ?>)">复制</button>
                            </div>

                            <?php $is_paid_file = file_payment_is_required($row); ?>
                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa <?php echo $is_paid_file ? 'fa-lock' : ($row['hide']==1?'fa-eye':'fa-eye-slash'); ?>"></i></div>
                                    <div class="manage-action-text">
                                        <h4><?php echo $is_paid_file ? '已隐藏（付费文件）' : ($row['hide']==1?'取消隐藏':'隐藏文件'); ?></h4>
                                        <p><?php echo $is_paid_file ? '付费文件不在文件广场展示，取消付费后自动恢复显示' : '在文件广场公共列表中'.($row['hide']==1?'显示':'隐藏').'该文件'; ?></p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="toggle_hide(<?php echo intval($row['id']); ?>)"<?php echo $is_paid_file ? ' disabled' : ''; ?>><?php echo $is_paid_file ? '已隐藏' : ($row['hide']==1?'显示':'隐藏'); ?></button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-lock"></i></div>
                                    <div class="manage-action-text">
                                        <h4>密码保护</h4>
                                        <p>设置或修改访问密码</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="set_password(<?php echo intval($row['id']); ?>)">设置</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-share-alt"></i></div>
                                    <div class="manage-action-text">
                                        <h4>分享设置</h4>
                                        <p>管理直链、普通链接、时效与公告</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="set_file_share(<?php echo intval($row['id']); ?>)">设置</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon"><i class="fa fa-yen"></i></div>
                                    <div class="manage-action-text">
                                        <h4>付费查看</h4>
                                        <p>当前：<?php echo intval($row['pay_enabled'] ?? 0) ? '¥'.number_format((float)$row['pay_price'],2).'，查看和下载需支付' : '免费'; ?></p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" onclick="set_file_price()">设置</button>
                            </div>

                            <div class="manage-action-item">
                                <div class="manage-action-info">
                                    <div class="manage-action-icon danger"><i class="fa fa-trash"></i></div>
                                    <div class="manage-action-text">
                                        <h4 class="is-danger">删除文件</h4>
                                        <p>永久删除该文件</p>
                                    </div>
                                </div>
                                <button type="button" class="cb-btn cb-btn-alt-danger cb-btn-sm" onclick="delete_confirm()">删除</button>
                            </div>
                        </div>
                    </div>
                    <?php }?>
                </div>
            </section>
        </div>

        <aside class="fv-side">
            <section class="cb-block">
                <div class="cb-block-head">
                    <h3 class="cb-block-title"><i class="fa fa-exclamation-circle fv-side-title-icon"></i><span>温馨提示</span></h3>
                </div>
                <div class="cb-block-body fv-side-body">
                    <?php echo $conf['gg_file']; ?>
                </div>
            </section>

            <section class="cb-block hidden-xs">
                <div class="cb-block-head">
                    <h3 class="cb-block-title"><i class="fa fa-qrcode fv-side-title-icon"></i><span>手机扫码下载</span></h3>
                </div>
                <div class="cb-block-body">
                    <div class="qrcode-wrapper">
                        <div class="qrcode-pad">
                            <div id="qrcode" style="width: 180px; height: 180px;"></div>
                        </div>
                    </div>
                </div>
            </section>
        </aside>
    </div>
</div>
<?php include SYSTEM_ROOT.'footer.php';?>
<script src="assets/js/qrcode.min.js"></script>
<script>
if(typeof QRCode !== 'undefined' && document.getElementById('qrcode')){
  new QRCode(document.getElementById('qrcode'), {
    text: <?php echo json_encode($thisurl, JSON_UNESCAPED_SLASHES); ?>,
    width: 180,
    height: 180,
    correctLevel: QRCode.CorrectLevel.M
  });
}
</script>
<?php if($filetype==2){?>
<script type="text/javascript" src="https://s4.zstatic.net/ajax/libs/aplayer/1.10.1/APlayer.min.js"></script>
<script type="text/javascript">
var ap = new APlayer({
  container: document.getElementById('aplayer'),
  loop: 'none',
  theme: '#0284c7',
  audio: [{
      title: <?php echo json_encode($name, JSON_UNESCAPED_UNICODE); ?>,
      author: 'none',
      url: <?php echo json_encode($viewurl_all, JSON_UNESCAPED_SLASHES); ?>,
      cover: './assets/img/music.png',
  }]
});
</script>
<?php }elseif($filetype==3 && $row['block']==0){?>
<script type="text/javascript" src="assets/js/ckplayer.min.js"></script>
<?php $plug = ''; if($type=='m3u8'){$plug='hls.js';?><script src="https://s4.zstatic.net/ajax/libs/hls.js/1.2.4/hls.min.js"></script><?php }?>
<?php if($type=='flv'||$type=='f4v'){$plug='flv.js';?><script src="https://s4.zstatic.net/ajax/libs/flv.js/1.6.2/flv.min.js"></script><?php }?>
<script type="text/javascript">
  var videoObject = {
    container: '.videoplayer',
    plug:<?php echo json_encode($plug); ?>,
    video:<?php echo json_encode($viewurl_all, JSON_UNESCAPED_SLASHES); ?>,
    webFull:true,
  };
  var player=new ckplayer(videoObject);
</script>
<?php }?>
<div id="folder-selector-tpl" style="display:none;">
    <div style="padding: 12px;">
        <div style="margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; gap: 8px;">
            <span>当前位置: <strong id="fs-current-path">/</strong></span>
            <span style="display: inline-flex; gap: 6px;">
                <button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm" onclick="loadSelectorFolder(fsCurrentParentId)">上一级</button>
                <button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm" onclick="loadSelectorFolder(0)">根目录</button>
            </span>
        </div>
        <div id="fs-tree" class="folder-tree-container"></div>
    </div>
</div>

<script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script>
<script src="https://s4.zstatic.net/ajax/libs/clipboard.js/1.7.1/clipboard.min.js"></script>
<script src="assets/js/file-tabs.js"></script>
<script>window.fileManagerReturnUrl = <?php echo json_encode($islogin2 ? 'user/disk.php' : 'tour/index.php'); ?>;</script>
<script>window.FILE_PAY_PRICE = <?php echo json_encode(number_format((float)($row['pay_price'] ?? 0), 2, '.', '')); ?>;</script>
<script src="<?php echo asset_url('js/file.js', $assetPrefix); ?>"></script>
</body>
</html>
