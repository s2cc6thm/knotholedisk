<?php

$verifycode = 1;

if(!function_exists("imagecreate") || !file_exists('code.php'))$verifycode=0;
define('IN_ADMIN', true);
include("../includes/common.php");
include_once(ROOT."security_password.php");
$humanVerifyEnabled = human_verify_enabled();
if ($humanVerifyEnabled) {
	$verifycode = 0;
}
if(isset($_POST['user']) && isset($_POST['pass'])){
	if (!\lib\LoginRateLimiter::isAllowed('admin', (string) $clientip, 6, 900)) {
		@header('Content-Type: text/html; charset=UTF-8');
		exit("<script language='javascript'>alert('登录尝试过多，请 15 分钟后重试！');history.go(-1);</script>");
	}
	if ($humanVerifyEnabled && !human_verify_verify(human_verify_read_payload($_POST), 'admin_login')) {
		\lib\LoginRateLimiter::recordFailure('admin', (string) $clientip, 6, 900);
		@header('Content-Type: text/html; charset=UTF-8');
		exit("<script language='javascript'>alert('人机验证未通过，请重试！');history.go(-1);</script>");
	}
	if(!isset($_SESSION['pass_error']))$_SESSION['pass_error']=0;
	$user=daddslashes($_POST['user']);
	$pass=daddslashes($_POST['pass']);
	$code=isset($_POST['code'])?daddslashes($_POST['code']):'';
	if ($verifycode==1 && (!$code || strtolower($code) != $_SESSION['vc_code'])) {
		unset($_SESSION['vc_code']);
		@header('Content-Type: text/html; charset=UTF-8');
		exit("<script language='javascript'>alert('验证码错误！');history.go(-1);</script>");
	}elseif($_SESSION['pass_error']>5) {
		@header('Content-Type: text/html; charset=UTF-8');
		exit("<script language='javascript'>alert('用户名或密码不正确！');history.go(-1);</script>");
	}else{
		$password_valid = false;
		if ($user == $conf['admin_user']) {
			$stored_password = $conf['admin_pwd'];
			if (is_password_hash($stored_password)) {
				$password_valid = password_verify_bcrypt($pass, $stored_password);
			} else {
				$password_valid = ($pass === $stored_password);
				if ($password_valid) {
					$new_hash = password_hash_bcrypt($pass);
					$DB->exec("UPDATE pre_config SET v=:v WHERE k='admin_pwd'", [':v'=>$new_hash]);
					$stored_password = $new_hash;
				}
			}
		}
		if ($password_valid) {
			\lib\LoginRateLimiter::reset('admin', (string) $clientip, 6, 900);
			$_SESSION['pass_error'] = 0;
			$admin_pwd_for_session = $stored_password;
			$session=md5($user.$admin_pwd_for_session.$password_hash);
			$expiretime=time()+2592000;
			$token=authcode("{$user}\t{$session}\t{$expiretime}", 'ENCODE', SYS_KEY);
			ob_clean();
			setcookie("admin_token", $token, ['expires'=>$expiretime,'path'=>'/','secure'=>is_https(),'httponly'=>true,'samesite'=>'Strict']);
			@header('Content-Type: text/html; charset=UTF-8');
			exit("<script language='javascript'>alert('登陆管理中心成功！');window.location.href='./';</script>");
		} else {
			\lib\LoginRateLimiter::recordFailure('admin', (string) $clientip, 6, 900);
			$_SESSION['pass_error']++;
			@header('Content-Type: text/html; charset=UTF-8');
			exit("<script language='javascript'>alert('用户名或密码不正确！');history.go(-1);</script>");
		}
	}
}elseif(isset($_GET['logout'])){
	setcookie("admin_token", "", ['expires'=>time()-2592000,'path'=>'/','secure'=>is_https(),'httponly'=>true,'samesite'=>'Strict']);
	@header('Content-Type: text/html; charset=UTF-8');
	exit("<script language='javascript'>alert('您已成功注销本次登陆！');window.location.href='./login.php';</script>");
}elseif($islogin==1){
	exit("<script language='javascript'>alert('您已登陆！');window.location.href='./';</script>");
}
$title='用户登录';
$brandName = trim((string) ($conf['site_name'] ?? '')) ?: '树洞网盘';
?>
<!DOCTYPE html>
<html lang="zh-CN" class="admin-login">
<head>
	<meta charset="UTF-8">
	<meta name="renderer" content="webkit">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow">
	<title>管理员登录 - <?php echo htmlspecialchars($brandName);?></title>
	<link href="../assets/css/admin-login.css?v=1" rel="stylesheet">
	<link href="../assets/css/verify.css?v=2" rel="stylesheet">
</head>
<body>
	<main class="ol-shell">
		<section class="ol-card">
			<div class="ol-brand">
				<div class="ol-mark">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>
				</div>
				<h1><?php echo htmlspecialchars($brandName);?></h1>
				<p>管理员登录</p>
			</div>
			<div class="ol-badges">
				<span class="ol-badge ol-badge--info">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>管理后台
				</span>
				<?php if($verifycode==1){?>
				<span class="ol-badge ol-badge--warning">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>图形验证码
				</span>
				<?php }?>
				<?php if(is_https()){?>
				<span class="ol-badge ol-badge--success">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><polyline points="9 12 11 14 15 10"/></svg>HTTPS 加密
				</span>
				<?php }?>
			</div>
			<form method="post" id="adminLoginForm">
				<input type="hidden" name="verify_payload" id="adminVerifyPayload" value="">
				<div class="ol-field">
					<label class="ol-sr-only" for="user">用户名</label>
					<input id="user" class="ol-input" type="text" name="user" placeholder="请输入管理员账号" autocomplete="username" required autofocus>
					<svg class="ol-field__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
				</div>
				<div class="ol-field ol-field--password">
					<label class="ol-sr-only" for="pass">密码</label>
					<input id="pass" class="ol-input" type="password" name="pass" placeholder="请输入登录密码" autocomplete="current-password" required>
					<svg class="ol-field__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
					<button type="button" class="ol-eye" id="passToggle" aria-label="显示密码" aria-pressed="false">
						<svg class="ol-eye__on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
						<svg class="ol-eye__off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
					</button>
				</div>
				<?php if($verifycode==1){?>
				<div class="ol-captcha">
					<div class="ol-field">
						<label class="ol-sr-only" for="code">验证码</label>
						<input id="code" class="ol-input" type="text" name="code" placeholder="请输入验证码" autocomplete="off" maxlength="8" required>
					</div>
					<img id="codeImg" class="ol-code" src="code.php?r=<?php echo time();?>" alt="验证码图片，点击刷新" title="点击刷新验证码">
				</div>
				<?php }?>
				<div class="ol-actions">
					<button type="reset" class="ol-btn ol-btn--ghost">清 空</button>
					<button type="submit" class="ol-btn ol-btn--primary">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>登 录
					</button>
				</div>
			</form>
			<div class="ol-divider">或</div>
			<a class="ol-home" href="../">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>返回站点首页
			</a>
		</section>
		<p class="ol-foot">&copy; <?php echo date('Y');?> <?php echo htmlspecialchars($brandName);?> &middot; 仅限授权管理员访问</p>
	</main>
	<script>window.CB_VERIFY = <?php echo json_encode(human_verify_client_config(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
	<script src="../assets/js/verify.js?v=2"></script>
	<script>
	(function () {
		var pass = document.getElementById('pass');
		var toggle = document.getElementById('passToggle');
		toggle.addEventListener('click', function () {
			var show = pass.type === 'password';
			pass.type = show ? 'text' : 'password';
			toggle.classList.toggle('is-visible', show);
			toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
			toggle.setAttribute('aria-label', show ? '隐藏密码' : '显示密码');
			pass.focus();
			pass.setSelectionRange(pass.value.length, pass.value.length);
		});
		var codeImg = document.getElementById('codeImg');
		if (codeImg) {
			codeImg.addEventListener('click', function () {
				codeImg.src = 'code.php?r=' + Date.now();
			});
		}
		var loginForm = document.getElementById('adminLoginForm');
		var verifyPayloadInput = document.getElementById('adminVerifyPayload');
		var submitting = false;
		window.addEventListener('pageshow', function (e) {
			if (e.persisted) {
				submitting = false;
			}
		});
		if (loginForm) {
			loginForm.addEventListener('submit', function (e) {
				if (!window.CBVerify || !window.CBVerify.isEnabled()) {
					return;
				}
				e.preventDefault();
				if (submitting) {
					return;
				}
				submitting = true;
				window.CBVerify.open({
					action: 'admin_login',
					title: '管理员登录验证',
					description: '请完成人机验证后登录管理后台'
				}).then(function (payload) {
					if (!payload) {
						submitting = false;
						return;
					}
					verifyPayloadInput.value = JSON.stringify(payload);
					HTMLFormElement.prototype.submit.call(loginForm);
				});
			});
		}
	})();
	</script>
</body>
</html>
