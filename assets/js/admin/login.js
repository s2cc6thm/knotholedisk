(function (window, document) {
    'use strict';
    const pass = document.getElementById('pass');
    const toggle = document.getElementById('passToggle');
    toggle.addEventListener('click', function () {
        const show = pass.type === 'password';
        pass.type = show ? 'text' : 'password';
        toggle.classList.toggle('is-visible', show);
        toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
        toggle.setAttribute('aria-label', show ? '隐藏密码' : '显示密码');
        pass.focus();
        pass.setSelectionRange(pass.value.length, pass.value.length);
    });
    const codeImg = document.getElementById('codeImg');
    if (codeImg) {
        codeImg.addEventListener('click', function () {
            codeImg.src = 'code.php?r=' + Date.now();
        });
    }
    const loginForm = document.getElementById('adminLoginForm');
    const verifyPayloadInput = document.getElementById('adminVerifyPayload');
    let submitting = false;
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            submitting = false;
        }
    });
    if (loginForm) {
        loginForm.addEventListener('submit', function (e) {
            const verifyApi = window.KD && window.KD.CBVerify;
            if (!verifyApi || !verifyApi.isEnabled()) {
                return;
            }
            e.preventDefault();
            if (submitting) {
                return;
            }
            submitting = true;
            verifyApi.open({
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
})(window, document);
