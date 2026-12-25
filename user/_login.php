<?php
declare(strict_types=1);
include("./includes/common.php");

if (!$conf['userlogin']) {
    @header('Content-Type: text/html; charset=UTF-8');
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"><link href="../assets/css/layer-theme.css?v=12" rel="stylesheet"><script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script><script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script></head><body><script>layer.msg("未开启用户登录", {icon: 2, time: 900}, function(){ window.location.href="../"; });</script></body></html>');
}

$siteTitleRaw = (string)($conf['title'] ?? '树洞网盘');
$titleLen = function_exists('mb_strlen') ? mb_strlen($siteTitleRaw, 'UTF-8') : strlen($siteTitleRaw);
if ($titleLen > 2 && function_exists('mb_substr')) {
    $brandMain = mb_substr($siteTitleRaw, 0, $titleLen - 2, 'UTF-8');
    $brandAccent = mb_substr($siteTitleRaw, -2, null, 'UTF-8');
} else {
    $brandMain = $siteTitleRaw;
    $brandAccent = '';
}
$brandIcon = trim((string)($conf['site_icon'] ?? ''));

if (isset($_GET['logout'])) {
    if (!checkRefererHost()) {
        exit();
    }
    setcookie("user_token", "", [
        'expires' => time() - 1,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    @header('Content-Type: text/html; charset=UTF-8');
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"><link href="../assets/css/layer-theme.css?v=12" rel="stylesheet"><script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script><script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script></head><body><script>layer.msg("您已成功注销本次登录！", {icon: 1, time: 900}, function(){ window.location.href="./login.php"; });</script></body></html>');
} elseif (isset($_GET['act']) && $_GET['act'] == 'connect') {
    if (ob_get_length()) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=UTF-8');

    $type = isset($_POST['type']) ? $_POST['type'] : (isset($_GET['type']) ? $_GET['type'] : null);
    if (!$type) {
        exit(json_encode(['code' => -1, 'msg' => 'no type']));
    }
    $bind_mode = isset($_POST['bind_mode']) ? $_POST['bind_mode'] : (isset($_GET['bind_mode']) ? $_GET['bind_mode'] : null);
    $flow = isset($_POST['flow']) ? $_POST['flow'] : (isset($_GET['flow']) ? $_GET['flow'] : null);

    if (!in_array($type, ['qq', 'wx'], true)) {
        exit(json_encode(['code' => -1, 'msg' => 'no valid type']));
    }
    if ($flow !== null && !in_array($flow, ['quick_register'], true)) {
        exit(json_encode(['code' => -1, 'msg' => 'no valid flow']));
    }

    if (!$conf['login_apiurl'] || !$conf['login_appid'] || !$conf['login_appkey']) {
        exit(json_encode(['code' => -1, 'msg' => '未配置好快捷登录接口信息']));
    }

    $Oauth = new \lib\Oauth($conf['login_apiurl'], $conf['login_appid'], $conf['login_appkey']);
    $state = md5(uniqid('', true) . time() . mt_rand());
    $callback = $siteurl . 'login.php?type=' . $type;
    $ctx = [
        'state' => $state,
        'type' => $type,
        'bind_mode' => $bind_mode,
        'flow' => $flow,
        'return' => ($bind_mode === 'bind' ? 'user_center.php' : './'),
        'ts' => time(),
    ];
    $ctxToken = authcode(json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'ENCODE', SYS_KEY, 600);
    setcookie('clogin_ctx', $ctxToken, time() + 600, '/');
    $_SESSION['bind_mode'] = $bind_mode;
    $_SESSION['Oauth_type'] = $type;
    $_SESSION['Oauth_state'] = $state;
    if ($flow === 'quick_register') {
        $_SESSION['Oauth_flow'] = 'quick_register';
    } else {
        unset($_SESSION['Oauth_flow']);
    }

    $res = $Oauth->login($type, $callback, $state);

    if (isset($res['code']) && $res['code'] == 0) {
        $result = ['code' => 0, 'url' => $res['url']];
    } elseif (isset($res['code'])) {
        $result = ['code' => -1, 'msg' => $res['msg']];
    } elseif ($res === null || $res === '') {
        $result = ['code' => -1, 'msg' => '快捷登录接口无响应，请检查接口地址是否正确: ' . $conf['login_apiurl']];
    } else {
        $result = ['code' => -1, 'msg' => '快捷登录接口返回未知格式: ' . substr((string)$res, 0, 100)];
    }
    exit(json_encode($result));
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'login') {
    if (ob_get_length()) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=UTF-8');

    if (!checkRefererHost()) {
        exit(json_encode(['code' => -1, 'msg' => '请求来源非法']));
    }

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $remember = isset($_POST['remember']) ? 1 : 0;
    $csrf_token = (string)($_POST['csrf_token'] ?? '');

    if (!$csrf_token || !isset($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrf_token)) {
        exit(json_encode(['code' => -1, 'msg' => '请求验证失败，请刷新页面重试']));
    }

    if (!\lib\LoginRateLimiter::isAllowed('user', (string) $clientip, 10, 900)) {
        http_response_code(429);
        exit(json_encode(['code' => -1, 'msg' => '登录尝试过多，请 15 分钟后重试'], JSON_UNESCAPED_UNICODE));
    }

    if (human_verify_enabled() && !human_verify_verify(human_verify_read_payload($_POST), 'user_login')) {
        \lib\LoginRateLimiter::recordFailure('user', (string) $clientip, 10, 900);
        exit(json_encode(['code' => -1, 'msg' => '人机验证未通过，请重试']));
    }

    if (empty($username) || empty($password)) {
        exit(json_encode(['code' => -1, 'msg' => '请输入用户名和密码']));
    }

    $userrow = $DB->getRow("SELECT * FROM pre_user WHERE username=:username LIMIT 1", [':username' => $username]);

    if (!$userrow) {
        \lib\LoginRateLimiter::recordFailure('user', (string) $clientip, 10, 900);
        exit(json_encode(['code' => -1, 'msg' => '用户名或密码错误']));
    }

    if (intval($userrow['enable']) === 0 && !empty($userrow['ban_until']) && strtotime($userrow['ban_until']) <= time()) {
        $DB->exec("UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid", [':uid' => intval($userrow['uid'])]);
        $userrow['enable'] = 1;
        $userrow['ban_until'] = null;
    }

    if ($userrow['enable'] == 0) {
        \lib\LoginRateLimiter::recordFailure('user', (string) $clientip, 10, 900);
        $banHint = !empty($userrow['ban_until']) ? '，解封时间：' . $userrow['ban_until'] : '';
        exit(json_encode(['code' => -1, 'msg' => '该账户已被封禁' . $banHint]));
    }

    if (!password_verify($password, $userrow['password'])) {
        \lib\LoginRateLimiter::recordFailure('user', (string) $clientip, 10, 900);
        exit(json_encode(['code' => -1, 'msg' => '用户名或密码错误']));
    }

    \lib\LoginRateLimiter::reset('user', (string) $clientip, 10, 900);

    $DB->exec("UPDATE pre_user SET loginip=:loginip, login_count=login_count+1, lasttime=NOW() WHERE uid=:uid", [
        ':loginip' => $clientip,
        ':uid' => $userrow['uid']
    ]);

    $guestIds = get_guest_file_ids();
    $sessionIds = (isset($_SESSION['fileids']) && count($_SESSION['fileids']) > 0) ? $_SESSION['fileids'] : [];
    $mergeIds = array_values(array_unique(array_merge($guestIds, $sessionIds)));
    $guest_token = get_guest_token();

    if (count($mergeIds) > 0) {
        $ids = array_reverse($mergeIds);
        $ids = array_values(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        }));
        if (count($ids) > 200) {
            $ids = array_splice($ids, 0, 200);
        }

        $params = [':uid' => (int) $userrow['uid']];
        $placeholders = [];
        foreach ($ids as $i => $fileId) {
            $key = ':id' . $i;
            $placeholders[] = $key;
            $params[$key] = $fileId;
        }

        if ($placeholders !== []) {
            $DB->exec(
                "UPDATE pre_file SET uid=:uid WHERE id IN (" . implode(',', $placeholders) . ") AND uid=0",
                $params
            );
        }
    }

    if ($guest_token) {
        $DB->exec("UPDATE pre_file SET uid=:uid WHERE guest_token=:token AND uid=0", [
            ':uid' => (int) $userrow['uid'],
            ':token' => $guest_token,
        ]);
    }

    set_guest_file_ids([]);

    $session = md5($userrow['username'] . $userrow['password'] . $password_hash);
    $expiretime = $remember ? time() + 2592000 : time() + 86400;
    $token = authcode("{$userrow['uid']}\t{$session}\t{$expiretime}", 'ENCODE', SYS_KEY);
    setcookie("user_token", $token, [
        'expires' => $expiretime,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    unset($_SESSION['csrf_token']);
    exit(json_encode(['code' => 0, 'msg' => '登录成功！', 'uid' => $userrow['uid'], 'redirect' => 'disk.php']));
} elseif (isset($_GET['code'], $_GET['state'])) {
    $ctx = null;
    if (isset($_COOKIE['clogin_ctx'])) {
        $ctxRaw = authcode(daddslashes($_COOKIE['clogin_ctx']), 'DECODE', SYS_KEY);
        if ($ctxRaw) {
            $decoded = json_decode($ctxRaw, true);
            if (is_array($decoded)) {
                $ctx = $decoded;
            }
        }
    }

    $stateExpected = null;
    if (is_array($ctx) && isset($ctx['state']) && is_string($ctx['state'])) {
        $stateExpected = $ctx['state'];
    } elseif (isset($_SESSION['Oauth_state'])) {
        $stateExpected = $_SESSION['Oauth_state'];
    }
    if ($stateExpected === null || $_GET['state'] !== $stateExpected) {
        sysmsg("<h2>The state does not match. You may be a victim of CSRF.</h2>");
    }

    if (isset($_GET['type']) && in_array($_GET['type'], ['qq', 'wx'], true)) {
        $type = $_GET['type'];
    } elseif (is_array($ctx) && isset($ctx['type']) && in_array($ctx['type'], ['qq', 'wx'], true)) {
        $type = $ctx['type'];
    } elseif (isset($_SESSION['Oauth_type']) && in_array($_SESSION['Oauth_type'], ['qq', 'wx'], true)) {
        $type = $_SESSION['Oauth_type'];
    } else {
        $type = 'qq';
    }
    $typename = $type == 'wx' ? '微信' : 'QQ';
    $bind_mode = is_array($ctx) && isset($ctx['bind_mode']) ? $ctx['bind_mode'] : (isset($_SESSION['bind_mode']) ? $_SESSION['bind_mode'] : null);
    $oauth_flow = is_array($ctx) && isset($ctx['flow']) ? $ctx['flow'] : (isset($_SESSION['Oauth_flow']) ? $_SESSION['Oauth_flow'] : null);
    $return_url = 'disk.php';

    $Oauth = new \lib\Oauth($conf['login_apiurl'], $conf['login_appid'], $conf['login_appkey']);
    $arr = $Oauth->callback();

    if (isset($arr['code']) && $arr['code'] == 0) {
        $openid = $arr['social_uid'];
        if (empty($openid) || !is_string($openid)) {
            sysmsg('获取' . $typename . '账号标识失败');
        }
        $nickname = trim((string)$arr['nickname']);
        if (empty($nickname) || $nickname == '-') {
            $nickname = $typename . '用户';
        }
        $faceimg = $arr['faceimg'];
    } elseif (isset($arr['code'])) {
        sysmsg('<h3>error:</h3>' . $arr['errcode'] . '<h3>msg  :</h3>' . $arr['msg']);
    } else {
        sysmsg('获取登录数据失败');
    }

    if ($bind_mode === 'bind' && $islogin2) {
        $isWx = $type === 'wx';
        $existsSql = $isWx
            ? "SELECT COUNT(*) FROM pre_user WHERE wx_openid=:openid"
            : "SELECT COUNT(*) FROM pre_user WHERE qq_openid=:openid";
        if ($DB->getColumn($existsSql, [':openid' => $openid]) > 0) {
            sysmsg('该' . $typename . '账号已被其他用户绑定');
        }

        $bindSql = $isWx
            ? "UPDATE pre_user SET wx_openid=:openid, faceimg=:faceimg WHERE uid=:uid"
            : "UPDATE pre_user SET qq_openid=:openid, faceimg=:faceimg WHERE uid=:uid";
        $DB->exec($bindSql, [
            ':openid' => $openid,
            ':faceimg' => $faceimg,
            ':uid' => $uid
        ]);

        setcookie('clogin_ctx', '', time() - 1, '/');
        unset($_SESSION['bind_mode'], $_SESSION['Oauth_flow'], $_SESSION['Oauth_type'], $_SESSION['Oauth_state']);
        exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"><link href="../assets/css/layer-theme.css?v=12" rel="stylesheet"><script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script><script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script></head><body><script>layer.msg("' . $typename . '账号绑定成功！", {icon: 1, time: 900}, function(){ window.location.href="user_center.php"; });</script></body></html>');
    }

    if ($bind_mode === 'bind' && !$islogin2) {
        setcookie('clogin_ctx', '', time() - 1, '/');
        unset($_SESSION['bind_mode'], $_SESSION['Oauth_flow'], $_SESSION['Oauth_type'], $_SESSION['Oauth_state']);
        sysmsg('登录状态已失效，请先登录后再发起绑定。');
    }

    if ($oauth_flow === 'quick_register') {
        setcookie('clogin_ctx', '', time() - 1, '/');
        unset($_SESSION['bind_mode'], $_SESSION['Oauth_flow'], $_SESSION['Oauth_type'], $_SESSION['Oauth_state']);
        $username = $type . '_' . substr($openid, -8);
        $password = substr(md5($openid . time()), 0, 8);

        $counter = 1;
        $base_username = $username;
        while ($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE username=:username", [':username' => $username]) > 0) {
            $username = $base_username . $counter;
            $counter++;
        }

        $pwd_hash_new = password_hash($password, PASSWORD_DEFAULT);
        $isWx = $type === 'wx';
        $result = $DB->exec("INSERT INTO pre_user (username, password, nickname, qq_openid, wx_openid, faceimg, enable, regip, loginip, addtime, lasttime) VALUES (:username, :password, :nickname, :qq_openid, :wx_openid, :faceimg, 1, :regip, :regip, NOW(), NOW())", [
            ':username' => $username,
            ':password' => $pwd_hash_new,
            ':nickname' => $nickname,
            ':qq_openid' => $isWx ? null : $openid,
            ':wx_openid' => $isWx ? $openid : null,
            ':faceimg' => $faceimg,
            ':regip' => $clientip
        ]);

        if (!$result) {
            sysmsg('快速注册失败：' . $DB->error());
        }

        @header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>注册成功 - <?php echo htmlspecialchars($siteTitleRaw); ?></title>
    <link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet">
    <link href="../assets/css/auth-split.css?v=1" rel="stylesheet">
</head>
<body>
<div class="auth-page">
    <aside class="auth-visual">
        <div class="auth-visual-bottom">
            <p class="auth-slogan">Data Driven, Intelligent Future.</p>
            <p class="auth-meta"><?php echo htmlspecialchars($siteTitleRaw); ?> | Copyright &copy; <?php echo date('Y'); ?></p>
        </div>
    </aside>
    <main class="auth-main">
        <div class="auth-panel">
            <a class="auth-brand-row" href="../">
                <?php if($brandIcon !== ''): ?><span class="auth-brand-icon"><i class="fa <?php echo htmlspecialchars($brandIcon); ?>"></i></span><?php endif; ?>
                <span class="auth-brand-name"><?php echo htmlspecialchars($brandMain); ?><?php if($brandAccent !== ''): ?><span><?php echo htmlspecialchars($brandAccent); ?></span><?php endif; ?></span>
            </a>
            <h1 class="auth-title">账户创建完成</h1>
            <p class="auth-subtitle auth-subtitle--compact">请保存系统为您生成的初始凭证</p>
            <div class="auth-result-box">
                <p><strong>登录账号：</strong><?php echo htmlspecialchars($username); ?></p>
                <p><strong>初始密码：</strong><strong style="color:#dc3545"><?php echo htmlspecialchars($password); ?></strong></p>
            </div>
            <div class="auth-result-warn">
                <i class="fa fa-exclamation-triangle"></i> 请妥善保存账号与初始密码，关闭页面后系统不再重复显示。
            </div>
            <a href="login.php" class="auth-submit">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path></svg>
                <span>前往登录</span>
            </a>
        </div>
    </main>
</div>
</body>
</html>
<?php
        exit;
    }

    $isWx = $type === 'wx';
    $lookupSql = $isWx
        ? "SELECT * FROM pre_user WHERE wx_openid=:openid LIMIT 1"
        : "SELECT * FROM pre_user WHERE qq_openid=:openid LIMIT 1";
    $userrow = $DB->getRow($lookupSql, [':openid' => $openid]);

    if (!$userrow) {
        setcookie('clogin_ctx', '', time() - 1, '/');
        unset($_SESSION['bind_mode'], $_SESSION['Oauth_flow'], $_SESSION['Oauth_type'], $_SESSION['Oauth_state']);

        $username = $type . '_' . substr($openid, -8);
        $password = substr(md5($openid . time()), 0, 8);

        $counter = 1;
        $base_username = $username;
        while ($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE username=:username", [':username' => $username]) > 0) {
            $username = $base_username . $counter;
            $counter++;
        }

        $pwd_hash = password_hash($password, PASSWORD_DEFAULT);
        $result = $DB->exec("INSERT INTO pre_user (username, password, nickname, qq_openid, wx_openid, faceimg, enable, regip, loginip, addtime, lasttime) VALUES (:username, :password, :nickname, :qq_openid, :wx_openid, :faceimg, 1, :regip, :regip, NOW(), NOW())", [
            ':username' => $username,
            ':password' => $pwd_hash,
            ':nickname' => $nickname,
            ':qq_openid' => $isWx ? null : $openid,
            ':wx_openid' => $isWx ? $openid : null,
            ':faceimg' => $faceimg,
            ':regip' => $clientip
        ]);

        if (!$result) {
            sysmsg('自动注册失败：' . $DB->error());
        }

        $uid = $DB->lastInsertId();
        $userrow = [
            'uid' => $uid,
            'username' => $username,
            'password' => $pwd_hash,
            'enable' => 1
        ];
    }

    if ($userrow['enable'] == 0) {
        sysmsg('当前用户已被禁止登录');
    }

    $DB->exec("UPDATE pre_user SET loginip=:loginip, login_count=login_count+1, lasttime=NOW() WHERE uid=:uid", [
        ':loginip' => $clientip,
        ':uid' => $userrow['uid']
    ]);

    $guest_token = get_guest_token();

    if (isset($_SESSION['fileids']) && count($_SESSION['fileids']) > 0) {
        $ids = array_reverse($_SESSION['fileids']);
        $ids = array_values(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        }));
        if (count($ids) > 200) {
            $ids = array_splice($ids, 0, 200);
        }

        $params = [':uid' => (int) $userrow['uid']];
        $placeholders = [];
        foreach ($ids as $i => $fileId) {
            $key = ':id' . $i;
            $placeholders[] = $key;
            $params[$key] = $fileId;
        }

        if ($placeholders !== []) {
            $DB->exec(
                "UPDATE pre_file SET uid=:uid WHERE id IN (" . implode(',', $placeholders) . ") AND uid=0",
                $params
            );
        }
    }

    if ($guest_token) {
        $DB->exec("UPDATE pre_file SET uid=:uid WHERE guest_token=:token AND uid=0", [
            ':uid' => (int) $userrow['uid'],
            ':token' => $guest_token,
        ]);
    }

    $guestIds = get_guest_file_ids();
    if (count($guestIds) > 0) {
        $guestIds = array_values(array_filter(array_map('intval', $guestIds), function ($id) {
            return $id > 0;
        }));
        if (count($guestIds) > 200) {
            $guestIds = array_splice($guestIds, 0, 200);
        }

        $params = [':uid' => (int) $userrow['uid']];
        $placeholders = [];
        foreach ($guestIds as $i => $fileId) {
            $key = ':gid' . $i;
            $placeholders[] = $key;
            $params[$key] = $fileId;
        }

        if ($placeholders !== []) {
            $DB->exec(
                "UPDATE pre_file SET uid=:uid WHERE id IN (" . implode(',', $placeholders) . ") AND uid=0",
                $params
            );
        }
        set_guest_file_ids([]);
    }

    $session = md5($userrow['username'] . $userrow['password'] . $password_hash);
    $expiretime = time() + 2592000;
    $token = authcode("{$userrow['uid']}\t{$session}\t{$expiretime}", 'ENCODE', SYS_KEY);
    if (ob_get_length()) {
        ob_clean();
    }
    setcookie("user_token", $token, [
        'expires' => $expiretime,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    setcookie('clogin_ctx', '', time() - 1, '/');
    unset($_SESSION['bind_mode'], $_SESSION['Oauth_flow'], $_SESSION['Oauth_type'], $_SESSION['Oauth_state']);
    exit("<script language='javascript'>window.location.href='" . addslashes($return_url) . "';</script>");
} elseif ($islogin2 == 1) {
    @header('Content-Type: text/html; charset=UTF-8');
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"><link href="../assets/css/layer-theme.css?v=12" rel="stylesheet"><script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script><script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script></head><body><script>layer.msg("您已登录！", {icon: 1, time: 900}, function(){ window.location.href="disk.php"; });</script></body></html>');
}

$title = '用户登录 - ' . $siteTitleRaw;
$csrf_token = csrf_token();
$quick_register_type = isset($_GET['quick_register']) ? (string)$_GET['quick_register'] : null;
@header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="renderer" content="webkit">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo htmlspecialchars($title); ?></title>
    <link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet">
    <link href="../assets/css/layer-theme.css?v=12" rel="stylesheet">
    <link href="../assets/css/auth-split.css?v=1" rel="stylesheet">
    <link href="../assets/css/verify.css?v=2" rel="stylesheet">
</head>
<body>
<div class="auth-page">
    <aside class="auth-visual">
        <div class="auth-visual-bottom">
            <p class="auth-slogan">Data Driven, Intelligent Future.</p>
            <p class="auth-meta"><?php echo htmlspecialchars($siteTitleRaw); ?> | Copyright &copy; <?php echo date('Y'); ?></p>
        </div>
    </aside>

    <main class="auth-main">
        <div class="auth-panel">
            <a class="auth-brand-row" href="../">
                <?php if($brandIcon !== ''): ?><span class="auth-brand-icon"><i class="fa <?php echo htmlspecialchars($brandIcon); ?>"></i></span><?php endif; ?>
                <span class="auth-brand-name"><?php echo htmlspecialchars($brandMain); ?><?php if($brandAccent !== ''): ?><span><?php echo htmlspecialchars($brandAccent); ?></span><?php endif; ?></span>
            </a>

            <h1 class="auth-title">用户访问认证</h1>
            <p class="auth-subtitle">请输入账号凭证...</p>

            <form id="loginForm" class="auth-form" method="post" novalidate>
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="auth-field">
                    <input id="login-user" class="auth-input" type="text" name="username" autocomplete="username" placeholder=" " aria-label="登录账号" required>
                    <label class="auth-float-label" for="login-user">登录账号</label>
                </div>

                <div class="auth-field">
                    <input id="login-password" class="auth-input" type="password" name="password" autocomplete="current-password" placeholder=" " aria-label="登录密码" required>
                    <label class="auth-float-label" for="login-password">登录密码</label>
                </div>

                <button type="submit" class="auth-submit" id="loginSubmitBtn">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path>
                    </svg>
                    <span>验证身份</span>
                </button>

                <div class="auth-extra">
                    <label class="auth-check">
                        <input type="checkbox" name="remember">
                        <span>记住我（30 天）</span>
                    </label>
                    <a href="../">返回首页</a>
                </div>
            </form>

            <?php if(!empty($conf['login_qq']) || !empty($conf['login_wx'])): ?>
            <div class="auth-divider">快捷登录</div>
            <div class="auth-oauth">
                <?php if(!empty($conf['login_qq'])): ?>
                <a href="javascript:connect('qq')" class="auth-oauth-btn is-qq"><i class="fa fa-qq"></i><span>QQ 登录</span></a>
                <?php endif; ?>
                <?php if(!empty($conf['login_wx'])): ?>
                <a href="javascript:connect('wx')" class="auth-oauth-btn is-wx"><i class="fa fa-wechat"></i><span>微信登录</span></a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <p class="auth-hint">
                还没有账号？<a href="register.php">立即注册</a> &nbsp;&middot;&nbsp; <a href="../tour/index.php">游客中心</a>
            </p>
        </div>
    </main>
</div>

<script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script>
<script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script>
<script>window.CB_VERIFY = <?php echo json_encode(human_verify_client_config(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="../assets/js/verify.js?v=2"></script>
<script>
$(document).ready(function() {
    function syncActiveFields() {
        $('.auth-input').each(function() {
            $(this).closest('.auth-field').toggleClass('is-active', $(this).val().length > 0);
        });
    }
    syncActiveFields();
    $(document).on('input change blur', '.auth-input', syncActiveFields);

    var shieldIconHtml = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path></svg><span>验证身份</span>';
    var loadingHtml = '<span class="auth-spinner" aria-hidden="true"></span><span>正在验证...</span>';

    $('#loginForm').on('submit', function(e) {
        e.preventDefault();

        var userVal = $.trim($('#login-user').val());
        var passVal = $('#login-password').val();
        $('.auth-field').removeClass('has-error');

        if (userVal === '') {
            $('#login-user').closest('.auth-field').addClass('has-error');
            layer.msg('请输入登录账号...', {icon: 0});
            $('#login-user').focus();
            return;
        }
        if (passVal === '') {
            $('#login-password').closest('.auth-field').addClass('has-error');
            layer.msg('请输入登录密码...', {icon: 0});
            $('#login-password').focus();
            return;
        }

        var submitBtn = $('#loginSubmitBtn');
        if (submitBtn.prop('disabled')) {
            return;
        }
        var formData = $(this).serialize();

        function submitLogin(payload) {
            submitBtn.prop('disabled', true).html(loadingHtml);
            var requestData = formData;
            if (payload) {
                requestData += '&verify_payload=' + encodeURIComponent(JSON.stringify(payload));
            }
            $.ajax({
                type: 'POST',
                url: 'login.php',
                data: requestData,
                dataType: 'json',
                success: function(response) {
                    if (response.code === 0) {
                        layer.msg(response.msg || '登录成功', {icon: 1, time: 900}, function() {
                            window.location.href = response.redirect || 'disk.php';
                        });
                    } else {
                        layer.msg(response.msg || '登录失败，请检查账号与密码', {icon: 2});
                        submitBtn.prop('disabled', false).html(shieldIconHtml);
                    }
                },
                error: function() {
                    layer.msg('网络连接失败，请稍后重试', {icon: 2});
                    submitBtn.prop('disabled', false).html(shieldIconHtml);
                }
            });
        }

        if (window.CBVerify && window.CBVerify.isEnabled()) {
            submitBtn.prop('disabled', true).html(loadingHtml);
            window.CBVerify.open({
                action: 'user_login',
                title: '用户登录验证',
                description: '请完成人机验证后继续登录'
            }).then(function(payload) {
                if (!payload) {
                    submitBtn.prop('disabled', false).html(shieldIconHtml);
                    return;
                }
                submitLogin(payload);
            });
        } else {
            submitLogin(null);
        }
    });

    <?php if($quick_register_type && in_array($quick_register_type, ['qq', 'wx'], true)): ?>
    setTimeout(function() {
        connect(<?php echo json_encode($quick_register_type); ?>, 'quick_register');
    }, 300);
    <?php endif; ?>
});

function connect(type, flow) {
    var ii = layer.load(2, {shade: [0.1, '#fff']});
    var postData = {type: type};
    if (flow) {
        postData.flow = flow;
    }
    $.ajax({
        type: 'POST',
        url: 'login.php?act=connect',
        data: postData,
        dataType: 'json',
        success: function(data) {
            layer.close(ii);
            if (data.code == 0) {
                window.location.href = data.url;
            } else {
                layer.msg(data.msg, {icon: 7});
            }
        },
        error: function(xhr) {
            layer.close(ii);
            var errorMsg = '网络错误，请稍后重试';
            try {
                var response = JSON.parse(xhr.responseText);
                if (response && response.msg) {
                    if (response.msg.indexOf('未配置') !== -1) {
                        errorMsg = '快捷登录接口未配置，请联系管理员';
                    } else if (response.msg.indexOf('来源非法') !== -1) {
                        errorMsg = '请求被拒绝，请刷新页面后重试';
                    } else {
                        errorMsg = response.msg;
                    }
                }
            } catch (e) {
                if (xhr.status === 0) {
                    errorMsg = '无法连接到服务器，请检查网络';
                } else if (xhr.status === 500) {
                    errorMsg = '服务器内部错误，请稍后重试';
                }
            }
            layer.msg(errorMsg, {icon: 2});
        }
    });
}
</script>
</body>
</html>
