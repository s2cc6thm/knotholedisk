<?php
$nosession=true;
$nosecu=true;
include("./includes/common.php");
if(!isset($_SESSION)) session_start();

$pwd = isset($_GET['pwd']) ? $_GET['pwd'] : null;
$hash = isset($_GET['hash']) ? $_GET['hash'] : null;

if(!empty($hash) && strpos($hash, '.') !== false){
    $hash = substr($hash, 0, strpos($hash, '.'));
}

if(empty($hash)){
    $path = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '';
    if(empty($path) && isset($_SERVER['REQUEST_URI'])){
        $request_uri = explode('?', $_SERVER['REQUEST_URI'])[0];
        $script_name = $_SERVER['SCRIPT_NAME'];
        if(strpos($request_uri, $script_name) === 0){
            $path = substr($request_uri, strlen($script_name));
        }elseif(preg_match('/view\.php\/(.+)$/', $request_uri, $matches)){
            $path = $matches[1];
        }
    }

    $url = '';
    if(!empty($path)){
        $urlarr=explode('/', $path);
        if (($length = count($urlarr)) > 0) {
            $url = $urlarr[$length-1];
            if(empty($url) && $length > 1) $url = $urlarr[$length-2];
        }
    }

    $extension=explode('&',$url);
    if (($length = count($extension)) > 1) {
        $url = $extension[0];
        if($pwd === null){
            $pwd = $extension[$length-1];
            if(substr($pwd, 0, 4) === 'pwd=') $pwd = substr($pwd, 4);
        }
    }

    if(strpos($url,".")){
        $hash=substr($url,0,strpos($url,"."));
    }else{
        $hash=$url;
    }
}

$row = $DB->getRow("SELECT * FROM `pre_file` WHERE hash=:hash AND lifecycle_status='active' limit 1", [':hash'=>$hash]);
if(!$row){
    header("HTTP/1.1 404 Not Found");
    header("Content-Type: text/plain");
    exit("File not found");
}
if($row['block']>=1){
    header("Content-type: ".minetype('gif'));
    readfile(ROOT.'assets/img/block.gif');
    exit;
}

$is_owner = ($islogin2 && intval($uid) === intval($row['uid'])) || (!$islogin2 && ((isset($_SESSION['fileids']) && in_array($row['id'], $_SESSION['fileids'])) || in_array($row['id'], get_guest_file_ids())) && strtotime($row['addtime'])>strtotime("-7 days"));
if (!file_share_access_allowed($row, $is_owner, 'direct')) { header('HTTP/1.1 404 Not Found'); exit('File not found'); }
if($row['pwd']!=null && !$is_owner){
    $is_valid = false;
    if($pwd !== null){
        $info = password_get_info($row['pwd']);
        if($info['algo'] != 0){
            if(password_verify($pwd, $row['pwd'])){
                $is_valid = true;
            }
        }else{
            if($row['pwd'] === $pwd){
                $is_valid = true;
            }
        }
    }
    if(!$is_valid){
        header('HTTP/1.1 403 Forbidden');
        ?>
    <!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta http-equiv="content-type" content="text/html;charset=utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>请输入密码查看文件</title>
    <link rel="stylesheet" href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script>
    <style>
    * { box-sizing: border-box; }
    body { display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 24px; background: #f4f7fb; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }
    .pwd-card { background: #fff; border: 1px solid #e1e8f0; border-radius: 18px; padding: 36px; max-width: 440px; width: 100%; text-align: center; box-shadow: 0 2px 8px rgba(20,39,70,.06); }
    .pwd-icon { width: 58px; height: 58px; background: #fff4d6; color: #c8870a; border-radius: 16px; display: flex; align-items: center; justify-content: center; margin: 0 auto 22px; }
    .pwd-icon i { font-size: 24px; }
    .pwd-card h1 { margin: 0 0 8px; font-size: 22px; color: #172b45; }
    .pwd-card p { margin: 0 0 22px; color: #718198; font-size: 14px; }
    .pwd-card input { width: 100%; height: 46px; padding: 0 14px; border: 1px solid #d9e3ed; border-radius: 9px; font-size: 14px; text-align: left; margin-bottom: 12px; }
    .pwd-card input:focus { outline: none; border-color: #0d9488; box-shadow: 0 0 0 3px rgba(13,148,136,.12); }
    .pwd-card button { width: 100%; height: 46px; background: #0d9488; color: #fff; border: none; border-radius: 9px; font-size: 14px; font-weight: 600; cursor: pointer; }
    .pwd-card button:hover { background: #0b8178; }
    .pwd-card button:focus-visible,.pwd-back a:focus-visible { outline: 3px solid rgba(13,148,136,.3); outline-offset: 2px; }
    .pwd-back { margin-top: 18px; }
    .pwd-back a { color: #0d827b; font-size: 13px; text-decoration: none; }
    .error-msg { color: #b42318; font-size: 13px; margin-bottom: 12px; display: none; }
    @media(max-width:480px) { .pwd-card { padding: 28px 22px; } }
    </style>
</head>
<body>
    <div class="pwd-card">
        <div class="pwd-icon"><i class="fa fa-lock"></i></div>
        <h1>文件已加密</h1>
        <p>请输入访问密码以查看文件</p>
        <div class="error-msg" id="error-msg"><i class="fa fa-exclamation-circle"></i> 密码错误，请重试</div>
        <form method="get" action="">
            <input type="hidden" name="hash" value="<?php echo htmlspecialchars($hash, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="password" name="pwd" id="pwd-input" placeholder="请输入访问密码" autofocus required>
            <button type="submit">验证密码</button>
        </form>
        <div class="pwd-back">
            <a href="javascript:history.back();"><i class="fa fa-arrow-left"></i> 返回上一页</a>
        </div>
    </div>
    <script>
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('pwd')) {
        document.getElementById('error-msg').style.display = 'block';
    }
    </script>
</body>
</html>
<?php
        exit;
    }
}

if (file_payment_is_required($row) && !file_payment_has_access($row, $uid)) {
    header('Location: file_pay.php?hash='.rawurlencode($row['hash']));
    exit;
}

if ($stor->exists($row['hash'])) {
    if (is_view($row['type']))
    {
        header("Access-Control-Allow-Origin: *");
        header("Access-Control-Allow-Methods: GET, HEAD, OPTIONS");
        header("Access-Control-Allow-Headers: Range");
        header("Access-Control-Expose-Headers: Content-Length, Content-Range");

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        if ($method === 'HEAD') {
            header("Content-Type: " . minetype($row['type']));
            header("Content-Length: " . intval($row['size']));
            if (\lib\StorHelper::is_range()) {
                header("Accept-Ranges: bytes");
            }
            exit;
        }

        $owner_uid = intval($row['uid']);
        $visitor_uid = intval($uid);
        $visitor_ip = $clientip;
        $is_owner = ($islogin2 && $owner_uid > 0 && $visitor_uid === $owner_uid);
        $is_admin = ($islogin == 1);

        $range = get_file_range($row['size']);
        $traffic_size = $range ? ($range[1] - $range[0] + 1) : intval($row['size']);

        if (!$is_owner && !$is_admin && $owner_uid > 0) {
            $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid'=>$owner_uid]);
            if ($user) {
                $quota = check_user_quota($user, false, 'traffic', $traffic_size);
                if ($quota['code'] !== 0) {
                    header("Content-type: " . minetype('gif'));
                    readfile(ROOT . 'assets/img/block.gif');
                    exit;
                }
            }
        }

        if (!$is_owner && !$is_admin) {
            $ban_check = check_guest_quota_with_ban($visitor_ip);
            if ($ban_check['code'] !== 0) {
                $message = sprintf(
                    '<div style="text-align:center;padding:50px 20px;">'.
                    '<h3 style="color:#dc3545;"><i class="fa fa-ban"></i> 访问受限</h3>'.
                    '<p style="margin:20px 0;color:#666;">%s</p>'.
                    '<p style="margin:20px 0;">'.
                    '<strong>解决方案：</strong><br/>'.
                    '1. 等待封禁时间结束后再次访问<br/>'.
                    '2. <a href="%s" style="color:#007bff;text-decoration:none;">注册账号</a> 登录后使用<br/>'.
                    '3. 联系网站管理员处理'.
                    '</p>'.
                    '</div>',
                    htmlspecialchars($ban_check['msg']),
                    $siteurl . 'login.php'
                );
                echo $message;
                exit;
            }
        }

        if (!$is_owner && !$is_admin && isset($conf['traffic_anomaly_detection']) && $conf['traffic_anomaly_detection'] == 1) {
            $anomaly = detect_traffic_anomaly($visitor_uid > 0 ? $visitor_uid : null, $visitor_uid == 0 ? $visitor_ip : null);
            if ($anomaly && $anomaly['is_anomaly']) {
                writeLog(sprintf("Traffic anomaly detected (preview) - UID:%d, IP:%s, AccessCount:%d, TotalTraffic:%d, Reason:%s",
                    $visitor_uid, $visitor_ip, $anomaly['access_count'], $anomaly['total_traffic'], $anomaly['anomaly_reason']));

                if ($owner_uid > 0) {
                    notify_traffic_anomaly_alert($owner_uid, $anomaly, 'owner', (string)$row['name']);
                }

                if ($visitor_uid == 0) {
                    $ban_reason = sprintf('检测到异常流量行为（%s）：%d分钟内访问%d次，总流量%s',
                        $anomaly['anomaly_reason'],
                        $anomaly['window_minutes'],
                        $anomaly['access_count'],
                        size_format($anomaly['total_traffic'])
                    );
                    $ban_duration = isset($conf['guest_ban_duration']) ? intval($conf['guest_ban_duration']) : 86400;
                    ban_ip($visitor_ip, 'auto', $ban_reason, $ban_duration, 0, [
                        'trigger_count' => $anomaly['access_count'],
                        'traffic_used' => $anomaly['total_traffic'],
                        'avg_traffic' => $anomaly['avg_traffic'],
                        'anomaly_reason' => $anomaly['anomaly_reason']
                    ]);

                    $message = sprintf(
                        '<div style="text-align:center;padding:50px 20px;">'.
                        '<h3 style="color:#dc3545;"><i class="fa fa-ban"></i> 访问受限</h3>'.
                        '<p style="margin:20px 0;color:#666;">您的IP已被临时封禁，原因：%s，解封时间：%s</p>'.
                        '<p style="margin:20px 0;">'.
                        '<strong>解决方案：</strong><br/>'.
                        '1. 等待封禁时间结束后再次访问<br/>'.
                        '2. <a href="%s" style="color:#007bff;text-decoration:none;">注册账号</a> 登录后使用<br/>'.
                        '3. 联系网站管理员处理'.
                        '</p>'.
                        '</div>',
                        htmlspecialchars($ban_reason),
                        date('Y-m-d H:i:s', time() + $ban_duration),
                        $siteurl . 'login.php'
                    );
                    echo $message;
                    exit;
                }

                if ($visitor_uid > 0) {
                    $user_anomaly_ban = isset($conf['user_anomaly_ban_enabled']) ? intval($conf['user_anomaly_ban_enabled']) : 0;
                    if ($user_anomaly_ban === 1) {
                        $ban_duration = isset($conf['user_anomaly_ban_duration']) ? intval($conf['user_anomaly_ban_duration']) : 86400;
                        $ban_end = date('Y-m-d H:i:s', time() + max(60, $ban_duration));

                        $DB->exec("UPDATE pre_user SET enable=0, ban_until=:ban_until WHERE uid=:uid", [':ban_until' => $ban_end, ':uid' => $visitor_uid]);
                        writeLog(sprintf("User banned for anomaly (preview) - UID:%d, Reason:%s, Duration:%d seconds",
                            $visitor_uid, $anomaly['anomaly_reason'], $ban_duration));

                        notify_traffic_anomaly_alert($visitor_uid, $anomaly, 'visitor', (string)$row['name'], $ban_end);

                        setcookie("user_token", "", [
                            'expires' => time() - 3600,
                            'path' => '/',
                            'secure' => is_https(),
                            'httponly' => true,
                            'samesite' => 'Lax',
                        ]);

                        $message = sprintf(
                            '<div style="text-align:center;padding:50px 20px;">'.
                            '<h3 style="color:#dc3545;"><i class="fa fa-ban"></i> 账号已被封禁</h3>'.
                            '<p style="margin:20px 0;color:#666;">您的账号因检测到异常流量行为已被临时封禁</p>'.
                            '<p style="margin:20px 0;color:#666;">原因：%s（%d分钟内访问%d次）</p>'.
                            '<p style="margin:20px 0;">'.
                            '<strong>解封时间：%s</strong><br/>'.
                            '如有疑问请联系网站管理员'.
                            '</p>'.
                            '</div>',
                            htmlspecialchars($anomaly['anomaly_reason']),
                            $anomaly['window_minutes'],
                            $anomaly['access_count'],
                            $ban_end
                        );
                        echo $message;
                        exit;
                    } else {
                        notify_traffic_anomaly_alert($visitor_uid, $anomaly, 'visitor', (string)$row['name']);
                    }
                }
            } elseif ($owner_uid > 0) {
                $owner_anomaly = detect_traffic_anomaly(null, null, null, null, null, $owner_uid);
                if ($owner_anomaly && $owner_anomaly['is_anomaly']) {
                    notify_traffic_anomaly_alert($owner_uid, $owner_anomaly, 'owner', (string)$row['name']);
                }
            }
        }

        $charged = false;
        $log_id = 0;

        if (!$is_owner && !$is_admin) {
            if ($owner_uid > 0) {
                $consume = consume_user_traffic($owner_uid, $traffic_size);
                if ($consume['code'] !== 0) {
                    header("Content-type: " . minetype('gif'));
                    readfile(ROOT . 'assets/img/block.gif');
                    exit;
                }
                $charged = true;
            }

            if (isset($conf['traffic_log_enabled']) && $conf['traffic_log_enabled'] == 1) {
                if (log_traffic_usage(
                    $row['id'],
                    $row['hash'],
                    $row['name'],
                    $row['size'],
                    $row['type'],
                    $owner_uid,
                    $visitor_uid,
                    $visitor_ip,
                    'preview',
                    $traffic_size,
                    $range ? $range[0] : null,
                    $range ? $range[1] : null
                )) {
                    $log_id = intval($DB->lastInsertId());
                }
            }
        }

        $DB->exec("UPDATE `pre_file` SET `lasttime`=NOW(),`count`=`count`+1 WHERE `id`=:id", [':id' => intval($row['id'])]);

        $ok = file_output($hash, $row['type'], $row['size'], $row['name'], true, $is_admin);
        if ($ok === false && $charged) {
            refund_user_traffic($owner_uid, $traffic_size);
            if ($log_id > 0) {
                $DB->exec("DELETE FROM pre_traffic_log WHERE id=:id", [':id' => $log_id]);
            }
        }
    } else {
        header("HTTP/1.1 415 Unsupported Media Type");
        header("Content-Type: text/plain");
        exit("File type not supported for preview");
    }
} else {
    header("HTTP/1.1 404 Not Found");
    header("Content-Type: text/plain");
    exit("File not found in storage");
}
