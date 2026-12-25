<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Mail\EmailCodeType;
use RainbowDrive\Mail\EmailSender;
use RainbowDrive\Mail\EmailVerify;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class UserRegistrationService
{
    private UserAuthRepository $repo;
    private EmailSender $emailSender;
    private EmailVerify $emailVerify;

    public function __construct(
        ConnectionInterface $db,
        private string $clientIp
    ) {
        $this->repo = new UserAuthRepository($db);
        $this->emailSender = EmailSender::fromDatabase($db);
        $this->emailVerify = new EmailVerify($db, $this->emailSender);
    }

    public function emailEnabled(): bool
    {
        return $this->emailSender->isReady();
    }

    public function checkUsername(array $post): array
    {
        if (!Http::checkRefererHost() || !Security::csrfVerify()) {
            return ['available' => false];
        }
        $username = trim((string) ($post['check_username'] ?? ''));
        if ($username === '' || preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username) !== 1) {
            return ['available' => false];
        }
        return ['available' => !$this->repo->usernameExists($username)];
    }

    public function sendCode(array $post): array
    {
        if (!Http::checkRefererHost()) {
            return ['code' => -1, 'msg' => '请求来源非法'];
        }
        if (!Security::csrfVerify()) {
            return ['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'];
        }
        if (Security::humanVerifyEnabled() && !Security::humanVerifyVerify(Security::humanVerifyReadPayload($post), 'register_code')) {
            return ['code' => -1, 'msg' => '人机验证未通过，请重试'];
        }
        if (!$this->emailEnabled()) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim((string) ($post['email'] ?? ''));
        if ($email === '') {
            return ['code' => -1, 'msg' => '请输入邮箱地址'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        if ($this->emailVerify->isEmailRegistered($email)) {
            return ['code' => -1, 'msg' => '该邮箱已被注册'];
        }
        return $this->emailVerify->sendCode($email, EmailCodeType::REGISTER->value);
    }

    public function register(array $post): array
    {
        if (!Http::checkRefererHost()) {
            return ['code' => -1, 'msg' => '请求来源非法'];
        }
        if (!Security::csrfVerify()) {
            return ['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'];
        }
        $username = trim((string) ($post['username'] ?? ''));
        $password = (string) ($post['password'] ?? '');
        $confirmPassword = (string) ($post['confirm_password'] ?? '');
        $nickname = trim((string) ($post['nickname'] ?? ''));
        $email = trim((string) ($post['email'] ?? ''));
        $emailCode = trim((string) ($post['email_code'] ?? ''));
        if ($username === '') {
            return ['code' => -1, 'msg' => '请输入用户名'];
        }
        if (preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username) !== 1) {
            return ['code' => -1, 'msg' => '用户名必须为4-20位字母、数字或下划线'];
        }
        if ($password === '') {
            return ['code' => -1, 'msg' => '请输入密码'];
        }
        if (strlen($password) < 6) {
            return ['code' => -1, 'msg' => '密码长度不能少于6位'];
        }
        if ($password !== $confirmPassword) {
            return ['code' => -1, 'msg' => '两次输入的密码不一致'];
        }
        if ($nickname === '') {
            $nickname = $username;
        }
        if (mb_strlen($nickname, 'UTF-8') > 20) {
            return ['code' => -1, 'msg' => '昵称不能超过20个字符'];
        }
        if ($this->emailEnabled()) {
            if ($email === '') {
                return ['code' => -1, 'msg' => '请输入邮箱地址'];
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ['code' => -1, 'msg' => '邮箱格式不正确'];
            }
            if ($this->emailVerify->isEmailRegistered($email)) {
                return ['code' => -1, 'msg' => '该邮箱已被注册'];
            }
            if ($emailCode === '') {
                return ['code' => -1, 'msg' => '请输入邮箱验证码'];
            }
            $verifyResult = $this->emailVerify->verifyCode($email, $emailCode, EmailCodeType::REGISTER->value);
            if (($verifyResult['code'] ?? -1) !== 0) {
                return ['code' => -1, 'msg' => '验证码错误或已过期'];
            }
        }
        if ($this->repo->usernameExists($username)) {
            return ['code' => -1, 'msg' => '用户名已存在'];
        }
        $result = $this->repo->createRegisteredUser(
            $username,
            password_hash($password, PASSWORD_DEFAULT),
            $email,
            $nickname,
            $this->clientIp
        );
        if (!$result) {
            return ['code' => -1, 'msg' => '注册失败，请稍后重试'];
        }
        unset($_SESSION['csrf_token']);
        return ['code' => 0, 'msg' => '注册成功！即将跳转到登录页面...'];
    }
}
