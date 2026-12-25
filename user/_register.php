<?php
require_once __DIR__ . '/../includes/common.php';

if (!$conf['userlogin']) {
    @header('Content-Type: text/html; charset=UTF-8');
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"><link href="' . asset_url('css/layer-theme.css', '../assets/') . '" rel="stylesheet"><script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script><script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script></head><body><script>layer.msg("未开启用户注册", {icon: 2, time: 900}, function(){ window.location.href="../"; });</script></body></html>');
}

if ($islogin2 == 1) {
    @header('Content-Type: text/html; charset=UTF-8');
    exit('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css" rel="stylesheet"><link href="' . asset_url('css/layer-theme.css', '../assets/') . '" rel="stylesheet"><script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script><script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script></head><body><script>layer.msg("您已登录！", {icon: 1, time: 900}, function(){ window.location.href="disk.php"; });</script></body></html>');
}

$emailVerify = new \lib\EmailVerify();
$emailSender = new \lib\EmailSender();
$emailEnabled = $emailSender->isReady();

if (isset($_POST['check_username'])) {
    @header('Content-Type: application/json; charset=UTF-8');
    if (!checkRefererHost()) {
        exit(json_encode(['available' => false]));
    }
    $username = trim((string)$_POST['check_username']);
    if (empty($username) || !preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username)) {
        exit(json_encode(['available' => false]));
    }
    $exists = $DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE username=:username", [':username' => $username]) > 0;
    exit(json_encode(['available' => !$exists]));
}

if (isset($_POST['action']) && $_POST['action'] == 'send_code') {
    @header('Content-Type: application/json; charset=UTF-8');
    if (!checkRefererHost()) {
        exit(json_encode(['code' => -1, 'msg' => '请求来源非法']));
    }

    if (human_verify_enabled() && !human_verify_verify(human_verify_read_payload($_POST), 'register_code')) {
        exit(json_encode(['code' => -1, 'msg' => '人机验证未通过，请重试']));
    }

    if (!$emailEnabled) {
        exit(json_encode(['code' => -1, 'msg' => '邮件功能未启用']));
    }

    $email = trim((string)($_POST['email'] ?? ''));

    if (empty($email)) {
        exit(json_encode(['code' => -1, 'msg' => '请输入邮箱地址']));
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        exit(json_encode(['code' => -1, 'msg' => '邮箱格式不正确']));
    }

    if ($emailVerify->isEmailRegistered($email)) {
        exit(json_encode(['code' => -1, 'msg' => '该邮箱已被注册']));
    }

    $result = $emailVerify->sendCode($email, 'register');
    exit(json_encode($result));
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    @header('Content-Type: application/json; charset=UTF-8');

    if (!checkRefererHost()) {
        exit(json_encode(['code' => -1, 'msg' => '请求来源非法']));
    }

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm_password = (string)($_POST['confirm_password'] ?? '');
    $nickname = trim((string)($_POST['nickname'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $email_code = trim((string)($_POST['email_code'] ?? ''));
    $csrf_token = (string)($_POST['csrf_token'] ?? '');

    if (!$csrf_token || !isset($_SESSION['csrf_token']) || $csrf_token != $_SESSION['csrf_token']) {
        exit(json_encode(['code' => -1, 'msg' => '请求验证失败，请刷新页面重试']));
    }

    if (empty($username)) {
        exit(json_encode(['code' => -1, 'msg' => '请输入用户名']));
    }
    if (!preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username)) {
        exit(json_encode(['code' => -1, 'msg' => '用户名必须为4-20位字母、数字或下划线']));
    }

    if (empty($password)) {
        exit(json_encode(['code' => -1, 'msg' => '请输入密码']));
    }
    if (strlen($password) < 6) {
        exit(json_encode(['code' => -1, 'msg' => '密码长度不能少于6位']));
    }
    if ($password != $confirm_password) {
        exit(json_encode(['code' => -1, 'msg' => '两次输入的密码不一致']));
    }

    if (empty($nickname)) {
        $nickname = $username;
    }
    if (mb_strlen($nickname, 'UTF-8') > 20) {
        exit(json_encode(['code' => -1, 'msg' => '昵称不能超过20个字符']));
    }

    if ($emailEnabled) {
        if (empty($email)) {
            exit(json_encode(['code' => -1, 'msg' => '请输入邮箱地址']));
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            exit(json_encode(['code' => -1, 'msg' => '邮箱格式不正确']));
        }

        if ($emailVerify->isEmailRegistered($email)) {
            exit(json_encode(['code' => -1, 'msg' => '该邮箱已被注册']));
        }

        if (empty($email_code)) {
            exit(json_encode(['code' => -1, 'msg' => '请输入邮箱验证码']));
        }

        $verifyResult = $emailVerify->verifyCode($email, $email_code, 'register');
        if ($verifyResult['code'] !== 0) {
            exit(json_encode(['code' => -1, 'msg' => '验证码错误或已过期']));
        }
    }

    if ($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE username=:username", [':username' => $username]) > 0) {
        exit(json_encode(['code' => -1, 'msg' => '用户名已存在']));
    }

    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    $result = $DB->exec("INSERT INTO `pre_user` (`username`, `password`, `email`, `nickname`, `enable`, `regip`, `loginip`, `addtime`, `lasttime`) VALUES (:username, :password, :email, :nickname, 1, :regip, :regip, NOW(), NOW())", [
        ':username' => $username,
        ':password' => $password_hash,
        ':email' => $email,
        ':nickname' => $nickname,
        ':regip' => $clientip
    ]);

    if (!$result) {
        exit(json_encode(['code' => -1, 'msg' => '注册失败：' . $DB->error()]));
    }

    unset($_SESSION['csrf_token']);
    exit(json_encode(['code' => 0, 'msg' => '注册成功！即将跳转到登录页面...']));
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

$title = '用户注册 - ' . $siteTitleRaw;
$csrf_token = csrf_token();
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
    <link href="<?php echo asset_url('css/layer-theme.css', '../assets/'); ?>" rel="stylesheet">
    <link href="<?php echo asset_url('css/auth-split.css', '../assets/'); ?>" rel="stylesheet">
    <link href="<?php echo asset_url('css/verify.css', '../assets/'); ?>" rel="stylesheet">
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

            <h1 class="auth-title">创建新账户</h1>
            <p class="auth-subtitle auth-subtitle--compact">填写账户信息开通云端空间...</p>

            <form id="registerForm" class="auth-form auth-form--compact" method="post" novalidate>
                <div class="auth-field">
                    <input id="reg-username" class="auth-input" type="text" name="username" autocomplete="username" placeholder=" " aria-label="用户名" required maxlength="20">
                    <label class="auth-float-label" for="reg-username">用户名（4-20位字母数字）</label>
                </div>
                <div id="usernameHint" class="auth-field-note">登录账号注册后不可修改</div>

                <div class="auth-field">
                    <input id="reg-password" class="auth-input" type="password" name="password" autocomplete="new-password" placeholder=" " aria-label="登录密码" required>
                    <label class="auth-float-label" for="reg-password">登录密码（至少 6 位）</label>
                </div>

                <div class="auth-field">
                    <input id="reg-password2" class="auth-input" type="password" name="confirm_password" autocomplete="new-password" placeholder=" " aria-label="确认密码" required>
                    <label class="auth-float-label" for="reg-password2">再次确认密码</label>
                </div>

                <?php if($emailEnabled): ?>
                <div class="auth-field">
                    <input id="reg-email" class="auth-input" type="email" name="email" autocomplete="email" placeholder=" " aria-label="邮箱地址" required>
                    <label class="auth-float-label" for="reg-email">绑定邮箱地址</label>
                </div>

                <div class="auth-code-row">
                    <div class="auth-field">
                        <input id="reg-code" class="auth-input" type="text" name="email_code" placeholder=" " aria-label="邮箱验证码" maxlength="6" required>
                        <label class="auth-float-label" for="reg-code">6 位邮箱验证码</label>
                    </div>
                    <button type="button" class="auth-code-btn" id="btnSendCode" onclick="sendRegisterCode()">获取验证码</button>
                </div>
                <?php else: ?>
                <input type="hidden" name="email" value="">
                <input type="hidden" name="email_code" value="">
                <?php endif; ?>

                <div class="auth-field">
                    <input id="reg-nickname" class="auth-input" type="text" name="nickname" placeholder=" " aria-label="昵称（可选）" maxlength="20">
                    <label class="auth-float-label" for="reg-nickname">昵称（可选，留空同用户名）</label>
                </div>

                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <button type="submit" class="auth-submit">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6V5.5l7.5-3zm0 2.2v14.6c3.1-1.4 5.2-4.6 5.2-8.4V6.7L12 4.7z"></path>
                    </svg>
                    <span>创建账户</span>
                </button>
            </form>

            <p class="auth-hint">
                已有账号？<a href="./login.php">返回登录</a> &nbsp;&middot;&nbsp; <a href="../">返回首页</a>
            </p>
        </div>
    </main>
</div>

<script src="https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js"></script>
<script src="https://s4.zstatic.net/ajax/libs/layer/2.3/layer.js"></script>
<script>var emailEnabled = <?php echo $emailEnabled ? 'true' : 'false'; ?>;</script>
<script>window.CB_VERIFY = <?php echo json_encode(human_verify_client_config(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="<?php echo asset_url('js/verify.js', '../assets/'); ?>"></script>
<script src="<?php echo asset_url('js/register.js', '../assets/'); ?>"></script>
</body>
</html>
