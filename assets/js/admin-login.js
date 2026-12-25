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
	
