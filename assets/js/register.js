(function () {
  'use strict';

  let countdown = 0;
  let countdownTimer = null;
  const emailEnabled = document.body.getAttribute('data-email-enabled') === '1';
  const defaultBtnHtml = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" ' +
    'aria-hidden="true"><path d="M12 2.5l7.5 3v5.4c0 4.9-3.1 9.1-7.5 10.6-4.4-1.5-7.5-5.7-7.5-10.6' +
    'V5.5l7.5-3zm0 2.16L6.5 6.72v4.18c0 3.95 2.4 7.4 5.5 8.74 3.1-1.34 5.5-4.79 5.5-8.74V6.72' +
    'L12 4.66z"/></svg>';
  const loadingBtnHtml = '<span class="auth-spinner" aria-hidden="true"></span><span>正在创建...</span>';

  function startCountdown() {
    countdown = 60;
    const btn = $('#btnSendCode');
    countdownTimer = setInterval(function () {
      countdown--;
      if (countdown <= 0) {
        clearInterval(countdownTimer);
        btn.prop('disabled', false).html('获取验证码');
      } else {
        btn.html(countdown + 's 后重试');
      }
    }, 1000);
  }

  function requestCode(email, btn, payload) {
    btn.prop('disabled', true).html('发送中...');
    const data = { action: 'send_code', email: email };
    if (payload) data.verify_payload = JSON.stringify(payload);
    $.ajax({
      type: 'POST',
      url: 'register.php',
      data: data,
      dataType: 'json',
      success: function (response) {
        if (response.code === 0) {
          layer.msg(response.msg, { icon: 1 });
          startCountdown();
        } else {
          layer.msg(response.msg, { icon: 2 });
          btn.prop('disabled', false).html('获取验证码');
        }
      },
      error: function () {
        layer.msg('网络错误，请稍后重试', { icon: 2 });
        btn.prop('disabled', false).html('获取验证码');
      }
    });
  }

  function sendRegisterCode() {
    if (!emailEnabled) {
      layer.msg('邮件功能未启用', { icon: 2 });
      return;
    }
    const emailInput = $('input[name="email"]');
    const email = $.trim(emailInput.val());
    if (!email) {
      layer.msg('请输入邮箱地址', { icon: 2 });
      emailInput.focus();
      return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      layer.msg('邮箱格式不正确', { icon: 2 });
      emailInput.focus();
      return;
    }
    const btn = $('#btnSendCode');
    const verifyApi = window.KD && window.KD.CBVerify;
    if (verifyApi && verifyApi.isEnabled()) {
      btn.prop('disabled', true).html('请完成验证...');
      verifyApi.open({
        action: 'register_code',
        title: '获取验证码验证',
        description: '请完成人机验证后发送邮箱验证码'
      }).then(function (payload) {
        if (!payload) {
          btn.prop('disabled', false).html('获取验证码');
          return;
        }
        requestCode(email, btn, payload);
      });
    } else {
      requestCode(email, btn, null);
    }
  }

  function checkUsername(username) {
    $.ajax({
      type: 'POST',
      url: 'register.php',
      data: { check_username: username },
      dataType: 'json',
      success: function (response) {
        if (response.available === false) {
          $('#usernameHint').removeClass('text-success').addClass('text-danger').text('该用户名已被占用');
        } else {
          $('#usernameHint').removeClass('text-danger').addClass('text-success').text('该用户名可以使用');
        }
      }
    });
  }

  $(document).ready(function () {
    function syncActiveFields() {
      $('.auth-input').each(function () {
        const input = $(this);
        input.closest('.auth-field').toggleClass('is-active', String(input.val()).length > 0);
      });
    }
    syncActiveFields();
    $(document).on('input change blur', '.auth-input', syncActiveFields);

    $('#btnSendCode').on('click', sendRegisterCode);

    $('#registerForm').on('submit', function (event) {
      event.preventDefault();
      const form = $(this);
      const submitBtn = form.find('button[type="submit"]');
      $('.auth-field').removeClass('has-error');

      const usernameInput = $('input[name="username"]');
      const username = $.trim(usernameInput.val());
      if (!/^[a-zA-Z0-9_]{4,20}$/.test(username)) {
        usernameInput.closest('.auth-field').addClass('has-error');
        layer.msg('用户名必须为4-20位字母、数字或下划线', { icon: 2 });
        usernameInput.focus();
        return;
      }

      const passwordInput = $('input[name="password"]');
      const password = passwordInput.val();
      const confirmInput = $('input[name="confirm_password"]');
      if (String(password).length < 6) {
        passwordInput.closest('.auth-field').addClass('has-error');
        layer.msg('密码长度不能少于6位', { icon: 2 });
        passwordInput.focus();
        return;
      }
      if (password !== confirmInput.val()) {
        confirmInput.closest('.auth-field').addClass('has-error');
        layer.msg('两次输入的密码不一致', { icon: 2 });
        confirmInput.focus();
        return;
      }

      if (emailEnabled) {
        const emailInput = $('input[name="email"]');
        const email = $.trim(emailInput.val());
        if (!email) {
          emailInput.closest('.auth-field').addClass('has-error');
          layer.msg('请输入邮箱地址', { icon: 2 });
          emailInput.focus();
          return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
          emailInput.closest('.auth-field').addClass('has-error');
          layer.msg('邮箱格式不正确', { icon: 2 });
          emailInput.focus();
          return;
        }
        const codeInput = $('input[name="email_code"]');
        if (!$.trim(codeInput.val())) {
          codeInput.closest('.auth-field').addClass('has-error');
          layer.msg('请输入邮箱验证码', { icon: 2 });
          codeInput.focus();
          return;
        }
      }

      submitBtn.prop('disabled', true).html(loadingBtnHtml);
      $.ajax({
        type: 'POST',
        url: 'register.php',
        data: form.serialize(),
        dataType: 'json',
        success: function (response) {
          if (response.code === 0) {
            layer.msg(response.msg, { icon: 1, time: 1200 }, function () {
              window.location.href = 'login.php';
            });
          } else {
            layer.msg(response.msg, { icon: 2 });
            submitBtn.prop('disabled', false).html(defaultBtnHtml);
          }
        },
        error: function () {
          layer.msg('网络错误，请稍后重试', { icon: 2 });
          submitBtn.prop('disabled', false).html(defaultBtnHtml);
        }
      });
    });

    $('input[name="username"]').on('blur', function () {
      const username = $.trim($(this).val());
      if (username.length >= 4 && /^[a-zA-Z0-9_]+$/.test(username)) {
        checkUsername(username);
      } else {
        $('#usernameHint').removeClass('text-danger text-success').text('4-20位字母、数字或下划线，注册后不可修改');
      }
    });
  });
})();
