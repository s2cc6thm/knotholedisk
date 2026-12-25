<?php

if(!defined('TEST_MODE')) {
    include("./includes/common.php");
}

$act = isset($_GET['act']) ? $_GET['act'] : null;
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';

if(!$act && $method !== 'POST' && !defined('TEST_MODE')){
    if($conf['forcelogin']==1 && !$islogin2) exit("<script language='javascript'>alert('请先登录！');window.location.href='./login.php';</script>");
    $title = '上传文件 - '.$conf['title'];
    $csrf_token = csrf_token();
    $selectedFolderId = isset($_GET['folder_id']) ? intval($_GET['folder_id']) : 0;
    if(!$islogin2) $selectedFolderId = 0;
    if($selectedFolderId > 0 && $islogin2){
        $folderRow = $DB->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:fid AND uid=:uid LIMIT 1", [':fid'=>$selectedFolderId, ':uid'=>$uid]);
        if(!$folderRow) $selectedFolderId = 0;
    }
    $folderOptionsHtml = '<option value="0">根目录</option>';
    if($islogin2){
        $foldersForSelect = $DB->getAll("SELECT folder_id,parent_id,name FROM pre_folder WHERE uid=:uid ORDER BY sort ASC, name ASC", [':uid'=>$uid]);
        $children = [];
        foreach($foldersForSelect as $f){
            $pid = intval($f['parent_id']);
            if(!isset($children[$pid])) $children[$pid] = [];
            $children[$pid][] = $f;
        }
        $buildOptions = function($parentId, $depth) use (&$buildOptions, &$children, $selectedFolderId){
            $html = '';
            if(!isset($children[$parentId])) return $html;
            foreach($children[$parentId] as $f){
                $fid = intval($f['folder_id']);
                $name = htmlspecialchars($f['name']);
                $prefix = str_repeat('　', max(0, $depth));
                $selected = $fid === $selectedFolderId ? ' selected' : '';
                $html .= '<option value="'.$fid.'"'.$selected.'>'.$prefix.$name.'</option>';
                $html .= $buildOptions($fid, $depth + 1);
            }
            return $html;
        };
        $folderOptionsHtml .= $buildOptions(0, 0);
    }
    $bodyClassExtra = 'page-upload';
    include SYSTEM_ROOT.'header.php';
?>
<link rel="stylesheet" href="<?php echo asset_url('css/upload.css', 'assets/'); ?>">

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 20%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-pulse" style="top: 35%; left: 82%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-cloud-upload"></i> 文件直传工作台</span>
            <h1>上传文件</h1>
            <p>支持拖拽文件或文件夹、点击选择或 Ctrl+V 粘贴文件，自动分片上传与秒传去重。</p>
        </div>
    </div>
</section>

<div class="upload-page">
    <input type="hidden" id="csrf_token" value="<?php echo $csrf_token; ?>">

    <section class="upload-panel">
        <div class="upload-panel-head">
            <?php if($islogin2){ ?>
            <label class="ul-field">
                <span class="ul-field-label">上传到</span>
                <select class="ul-select" id="folder_id">
                    <?php echo $folderOptionsHtml; ?>
                </select>
            </label>
            <?php } ?>
            <label class="ul-toggle">
                <input type="checkbox" id="show-home-chk" checked>
                <span class="ul-toggle-track"></span>
                <span class="ul-toggle-text">在首页显示</span>
            </label>
            <div class="ul-actions">
                <button type="button" class="ul-btn ul-btn--ghost" id="btn-clear">
                    <i class="fa fa-trash-o"></i> 清除已完成
                </button>
                <button type="button" class="ul-btn ul-btn--primary" id="btn-start">
                    <i class="fa fa-cloud-upload"></i> 开始上传
                </button>
            </div>
        </div>

        <div id="drop-zone" class="ul-drop-zone" role="group" aria-label="选择或拖入要上传的文件和文件夹">
            <span class="drop-zone-icon"><i class="fa fa-cloud-upload"></i></span>
            <strong class="drop-zone-title">拖拽文件或文件夹到这里</strong>
            <span class="drop-zone-text">或点击下方按钮选择文件、文件夹，支持批量上传</span>
            <div class="drop-zone-actions">
                <button type="button" class="ul-btn ul-btn--ghost" id="btn-pick-files">
                    <i class="fa fa-file-o"></i> 选择文件
                </button>
                <button type="button" class="ul-btn ul-btn--ghost" id="btn-pick-folder">
                    <i class="fa fa-folder-open-o"></i> 选择文件夹
                </button>
            </div>
            <span class="drop-zone-hint"><kbd>Ctrl</kbd> + <kbd>V</kbd> 直接粘贴上传</span>
            <input type="file" id="file-input" multiple style="display:none">
            <input type="file" id="folder-input" webkitdirectory directory multiple style="display:none">
        </div>
    </section>

    <section class="queue-panel">
        <div class="queue-head">
            <h2 class="queue-title">上传队列 <span class="queue-count" id="queue-count">0</span></h2>
            <span class="queue-summary" id="queue-summary"></span>
        </div>
        <ul class="queue-list" id="upload-file-list">
            <li class="queue-empty">
                <i class="fa fa-inbox"></i>
                <strong>暂无上传任务</strong>
                <span>拖入文件或点击上方区域开始</span>
            </li>
        </ul>
    </section>

    <div class="upload-mobile-bar">
        <button type="button" class="ul-btn ul-btn--ghost" id="btn-clear-bottom">
            <i class="fa fa-trash-o"></i> 清除已完成
        </button>
        <button type="button" class="ul-btn ul-btn--primary" id="btn-start-bottom">
            <i class="fa fa-cloud-upload"></i> 开始上传
        </button>
    </div>
</div>

<script>window.uploadCompleteRedirect = <?php echo json_encode($islogin2 ? 'user/disk.php' : 'tour/index.php'); ?>;</script>
<script src="<?php echo asset_url('js/spark-md5.min.js', 'assets/'); ?>"></script>
<script src="<?php echo asset_url('js/batch_upload.js', 'assets/'); ?>"></script>
<script src="<?php echo asset_url('js/upload_page.js', 'assets/'); ?>"></script>
<script src="https://s4.zstatic.net/ajax/libs/layer/3.5.1/layer.js"></script>

<?php
    include SYSTEM_ROOT.'footer.php';
    exit;
}

@header('Content-Type: application/json; charset=UTF-8');
if($method !== 'POST' && !checkRefererHost()){
    exit(json_encode(['code' => 403, 'msg' => '非法请求']));
}

class UploadController {
    private $db;
    private $stor;
    private $conf;
    private $uid;
    private $clientip;
    private $islogin;

    public function __construct($db, $stor, $conf, $uid, $clientip, $islogin) {
        $this->db = $db;
        $this->stor = $stor;
        $this->conf = $conf;
        $this->uid = $uid;
        $this->clientip = $clientip;
        $this->islogin = $islogin;

        if($this->islogin && isset($GLOBALS['userrow']) && $GLOBALS['userrow']['level'] > 0){
            $this->conf['upload_limit'] = 0;
            $this->conf['videoreview'] = 0;
            $this->conf['type_block'] = null;
            $this->conf['name_block'] = null;
        }
    }

    public function handleRequest() {
        $act = isset($_GET['act']) ? $_GET['act'] : null;

        try {
            if($this->conf['forcelogin'] == 1 && !$this->islogin) {
                throw new Exception("请先登录后上传");
            }

            if($act) {
                $this->checkCsrf();
            }

            switch($act) {
                case 'pre_upload':
                    $this->checkCsrf();
                    $this->preUpload();
                    break;
                case 'upload_part':
                    $this->checkCsrf();
                    $this->uploadPart();
                    break;
                case 'complete_upload':
                    $this->checkCsrf();
                    $this->completeUpload();
                    break;
                default:
                    echo json_encode(['code' => -4, 'msg' => 'No Act']);
                    break;
            }
        } catch (Exception $e) {
            echo json_encode(['code' => $e->getCode() ?: -1, 'msg' => $e->getMessage()]);
        }
    }

    private function preUpload() {
        $name = trim(htmlspecialchars($_POST['name'] ?? ''));
        $hash = trim($_POST['hash'] ?? '');
        $size = intval($_POST['size'] ?? 0);
        $show = isset($_POST['show']) ? intval($_POST['show']) : 1;
        $hide = ($show === 1) ? 0 : 1;
        $ispwd = intval($_POST['ispwd'] ?? 0);
        $pwd = ($ispwd == 1) ? trim(htmlspecialchars($_POST['pwd'] ?? '')) : null;
        $folder_id = isset($_POST['folder_id']) ? intval($_POST['folder_id']) : 0;
        $folder_id = max(0, $folder_id);
        $this->assertFolderWritable($folder_id);

        if(empty($name)) throw new Exception("文件名不能为空");
        if(!preg_match('/^[0-9a-z]{32}$/i', $hash)) throw new Exception("Hash格式错误");
        if($ispwd == 1 && !empty($pwd) && !preg_match('/^[a-zA-Z0-9]+$/', $pwd)) {
            throw new Exception("文件密码只能为字母和数字");
        }

        $ext = get_file_ext($name);
        $this->checkFileBlock($name, $ext);

        $limit_size = intval($this->conf['upload_size']);
        if($limit_size > 0 && $size > $limit_size * 1024 * 1024) {
            throw new Exception("上传文件大小限制{$limit_size}MB");
        }

        $this->checkDailyLimit();

        if ($this->uid) {
            $user = $this->db->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $this->uid]);
            if ($user) {
                $quota = check_user_quota($user, false, 'storage', $size);
                if ($quota['code'] !== 0) {
                    throw new Exception($quota['msg'] . "，请联系管理员");
                }
            }
        }

        $row = $this->db->getRow("SELECT * FROM pre_file WHERE hash=:hash", [':hash' => $hash]);

        $fileHelper = new \lib\File($this->db);
        $name = $fileHelper->getUniqueName($this->uid, $folder_id, $name);

        if($row) {
            $sql = "INSERT INTO `pre_file` (`name`,`type`,`size`,`hash`,`addtime`,`ip`,`hide`,`pwd`,`uid`,`folder_id`,`direct_share_enabled`,`normal_share_enabled`) VALUES (:name,:type,:size,:hash,NOW(),:ip,:hide,:pwd,:uid,:folder_id,0,0)";
            $params = [
                ':name' => $name,
                ':type' => $row['type'],
                ':size' => $row['size'],
                ':hash' => $hash,
                ':ip' => $this->clientip,
                ':hide' => $hide,
                ':pwd' => $pwd,
                ':uid' => $this->uid ? $this->uid : 0,
                ':folder_id' => $folder_id
            ];

            if($this->db->exec($sql, $params)) {
                $id = $this->db->lastInsertId();
                if (!$this->uid) {
                    $_SESSION['fileids'][] = $id;
                    add_guest_file_id($id);
                }

                if($this->uid){
                    $this->db->exec("UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid", [':size'=>$row['size'], ':uid'=>$this->uid]);
                    check_and_send_quota_alert($this->uid, 'storage');
                }

                echo json_encode([
                    'code' => 1,
                    'msg' => '文件上传成功！(秒传)',
                    'exists' => 0,
                    'hash' => $hash,
                    'name' => $name,
                    'size' => $row['size'],
                    'type' => $row['type'],
                    'id' => $id
                ]);
                return;
            } else {
                throw new Exception("数据库写入失败: " . $this->db->error());
            }
        }

        $upload_data = [
            'name' => $name,
            'hash' => $hash,
            'size' => $size,
            'ext' => $ext,
            'hide' => $hide,
            'pwd' => $pwd,
            'folder_id' => $folder_id
        ];

        if(\lib\StorHelper::is_cloud() && $this->conf['uploadfile_type'] == 1) {
            $param = $this->stor->getUploadParam($hash, $name, $limit_size * 1024 * 1024);
            if(!$param) throw new Exception("获取上传参数失败: " . $this->stor->errmsg());

            $upload_data['chunks'] = 1;
            $this->setSession($hash, $upload_data);

            echo json_encode([
                'code' => 0,
                'third' => true,
                'hash' => $hash,
                'url' => $param['url'],
                'post' => $param['post']
            ]);
        } else {
            $chunksize = 8 * 1024 * 1024;
            $chunks = ceil($size / $chunksize);
            $upload_data['chunks'] = $chunks;

            $this->setSession($hash, $upload_data);

            echo json_encode([
                'code' => 0,
                'third' => false,
                'hash' => $hash,
                'chunksize' => $chunksize,
                'chunks' => $chunks
            ]);
        }
    }

    private function uploadPart() {
        if(!isset($_FILES['file'])) throw new Exception("请选择文件");

        $chunk = intval($_POST['chunk'] ?? 0);
        $hash = trim($_POST['hash'] ?? '');

        $session_data = $this->getSession($hash);
        if(!$session_data) throw new Exception("参数校验失败，请刷新页面重试");

        if(!preg_match('/^[0-9a-z]{32}$/i', $hash)) throw new Exception("Hash格式错误");

        $chunks = intval($session_data['chunks']);
        $ext = $session_data['ext'];
        $tempFile = $_FILES['file']['tmp_name'];

        $real_hash = '';
        $real_size = 0;

        if($chunks > 1) {
            $partFile = sys_get_temp_dir() . '/' . $hash . '.part' . $chunk;
            if(!move_uploaded_file($tempFile, $partFile)) {
                throw new Exception("文件第{$chunk}分块上传失败");
            }

            if($chunks == $chunk) {
                $savePathTemp = file_part_merge($hash, $chunks);
                $real_hash = md5_file($savePathTemp);
                $real_size = filesize($savePathTemp);

                $result = $this->stor->savefile($hash, $savePathTemp, minetype($ext));
                if(!$result) throw new Exception("文件保存失败: " . $this->stor->errmsg());
                echo json_encode(['code' => 0, 'chunk' => $chunk, 'completed' => true]);
                return;
            } else {
                echo json_encode(['code' => 0, 'chunk' => $chunk]);
                return;
            }
        } else {
            $real_hash = md5_file($tempFile);
            $real_size = filesize($tempFile);
            $result = $this->stor->upload($hash, $tempFile, minetype($ext));
            if(!$result) throw new Exception("文件上传失败: " . $this->stor->errmsg());
        }

        if($real_size != $session_data['size']) throw new Exception("文件大小校验失败");
        if($real_hash != $hash) throw new Exception("文件MD5校验失败");

        echo json_encode(['code' => 0, 'completed' => true]);
    }

    private function completeUpload() {
        $hash = trim($_POST['hash'] ?? '');

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $session_data = $this->getSession($hash);
        if(!$session_data) throw new Exception("参数校验失败，请刷新页面重试");

        $this->finalizeUpload($hash, $session_data);
    }

    private function finalizeUpload($hash, $session_data) {
        if(!preg_match('/^[0-9a-z]{32}$/i', $hash)) throw new Exception("Hash格式错误");

        $fileHelper = new \lib\File($this->db);

        $name = $session_data['name'];
        $folder_id = isset($session_data['folder_id']) ? intval($session_data['folder_id']) : 0;
        $folder_id = max(0, $folder_id);
        $this->assertFolderWritable($folder_id);

        $name = $fileHelper->getUniqueName($this->uid, $folder_id, $name);
        $session_data['name'] = $name;

        $row = $this->db->getRow("SELECT * FROM pre_file WHERE hash=:hash", [':hash' => $hash]);

        $data = [
            ':name' => $name,
            ':type' => $session_data['ext'],
            ':size' => $session_data['size'],
            ':hash' => $hash,
            ':ip' => $this->clientip,
            ':hide' => isset($session_data['hide']) ? $session_data['hide'] : 0,
            ':pwd' => isset($session_data['pwd']) ? $session_data['pwd'] : null,
            ':uid' => $this->uid ? $this->uid : 0,
            ':folder_id' => $folder_id
        ];

        $sql = "INSERT INTO `pre_file` (`name`,`type`,`size`,`hash`,`addtime`,`ip`,`hide`,`pwd`,`uid`,`folder_id`,`direct_share_enabled`,`normal_share_enabled`) VALUES (:name,:type,:size,:hash,NOW(),:ip,:hide,:pwd,:uid,:folder_id,0,0)";

        if(!$this->db->exec($sql, $data)) {
            throw new Exception("数据库写入失败: " . $this->db->error());
        }

        $id = $this->db->lastInsertId();

        if($this->uid){
            $this->db->exec("UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid", [':size'=>$session_data['size'], ':uid'=>$this->uid]);
            check_and_send_quota_alert($this->uid, 'storage');
        }

        $this->checkContentSafety($id, $hash, $session_data['ext']);

        if (!$this->uid) {
            $_SESSION['fileids'][] = $id;
            add_guest_file_id($id);
        }
        $this->clearSession($hash);

        echo json_encode([
            'code' => 1,
            'msg' => '文件上传成功！',
            'exists' => 0,
            'hash' => $hash,
            'name' => $name,
            'size' => $session_data['size'],
            'type' => $session_data['ext'],
            'id' => $id
        ]);
    }

    private function checkContentSafety($id, $hash, $ext) {
        $type_image = explode('|', $this->conf['type_image']);
        $type_video = explode('|', $this->conf['type_video']);

        if($this->conf['green_check'] > 0 && in_array($ext, $type_image)) {
            if(checkImage($hash, $ext)) {
                $this->db->exec("UPDATE `pre_file` SET `block`=1 WHERE `id`='{$id}' LIMIT 1");
            }
        }
        if($this->conf['videoreview'] == 1 && in_array($ext, $type_video)) {
            $this->db->exec("UPDATE `pre_file` SET `block`=2 WHERE `id`='{$id}' LIMIT 1");
        }
    }

    private function checkCsrf() {
        if(!isset($_POST['csrf_token']) || $_POST['csrf_token'] != $_SESSION['csrf_token']) {
            throw new Exception("CSRF TOKEN ERROR", -1);
        }
    }

    private function checkFileBlock($name, $ext) {
        if($this->conf['type_block']) {
            $type_block = explode('|', $this->conf['type_block']);
            if(in_array($ext, $type_block)) throw new Exception("不支持上传该格式文件");
        }
        if($this->conf['name_block']) {
            $name_block = explode('|', $this->conf['name_block']);
            foreach($name_block as $row) {
                if(strpos($name, $row) !== false) throw new Exception("文件名包含违规字符");
            }
        }
    }

    private function assertFolderWritable($folderId) {
        if($folderId <= 0) return;
        if(!$this->uid) throw new Exception("请先登录后选择文件夹");
        $row = $this->db->getRow("SELECT folder_id FROM pre_folder WHERE folder_id=:fid AND uid=:uid LIMIT 1", [':fid'=>$folderId, ':uid'=>$this->uid]);
        if(!$row) throw new Exception("目标文件夹不存在或无权限");
    }

    private function checkDailyLimit() {
        if($this->conf['upload_limit'] > 0) {
            $thisday = date("Y-m-d 00:00:00");
            if($this->islogin) {
                $ipcount = $this->db->getColumn("SELECT count(*) from pre_file WHERE uid='{$this->uid}' AND addtime>='{$thisday}'");
            } else {
                $ipcount = $this->db->getColumn("SELECT count(*) from pre_file WHERE ip='{$this->clientip}' AND addtime>='{$thisday}'");
            }
            if($ipcount > $this->conf['upload_limit']) {
                throw new Exception("你今天上传文件的数量已超过限制");
            }
        }
    }

    private function stateFile($hash) {
        if(!preg_match('/^[0-9a-z]{32}$/i', $hash)) return null;
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $owner = $this->uid
            ? 'u' . intval($this->uid)
            : 's' . preg_replace('/[^a-zA-Z0-9]/', '', (string) session_id());
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'chupload_' . $owner . '_' . $hash . '.json';
    }

    private function setSession($hash, $data) {
        $file = $this->stateFile($hash);
        if($file) {
            @file_put_contents($file, json_encode($data), LOCK_EX);
            $this->cleanStaleStates();
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['upload_sessions'][$hash] = $data;
        $_SESSION['upload'] = $data;
    }

    private function getSession($hash) {
        $file = $this->stateFile($hash);
        if($file && is_file($file)) {
            $raw = @file_get_contents($file);
            if($raw !== false) {
                $data = json_decode($raw, true);
                if(is_array($data) && isset($data['hash']) && $data['hash'] === $hash) {
                    return $data;
                }
            }
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if(isset($_SESSION['upload_sessions'][$hash])) {
            return $_SESSION['upload_sessions'][$hash];
        }
        if(isset($_SESSION['upload']) && isset($_SESSION['upload']['hash']) && $_SESSION['upload']['hash'] == $hash) {
            return $_SESSION['upload'];
        }
        return null;
    }

    private function clearSession($hash) {
        $file = $this->stateFile($hash);
        if($file && is_file($file)) {
            @unlink($file);
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if(isset($_SESSION['upload_sessions'][$hash])) {
            unset($_SESSION['upload_sessions'][$hash]);
        }
        if(isset($_SESSION['upload']) && isset($_SESSION['upload']['hash']) && $_SESSION['upload']['hash'] == $hash) {
            unset($_SESSION['upload']);
        }
    }

    private function cleanStaleStates() {
        if(mt_rand(1, 40) !== 1) return;

        $files = @glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'chupload_*.json');
        if(!$files) return;

        $expire = time() - 86400;
        foreach($files as $file) {
            $mtime = @filemtime($file);
            if($mtime !== false && $mtime < $expire) {
                @unlink($file);
            }
        }
    }
}

if(!defined('TEST_MODE')) {
    $controller = new UploadController($DB, $stor, $conf, $uid, $clientip, $islogin2);
    $controller->handleRequest();
}
?>