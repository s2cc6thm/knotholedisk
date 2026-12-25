<?php

declare(strict_types=1);

/* API 注册服务：负责注册验证码发送、邮箱校验与用户创建，并返回含会话令牌的注册结果。 */

namespace RainbowDrive\Api\Auth;

use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Api\ApiInput;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Mail\EmailSender;
use RainbowDrive\Mail\EmailVerify;

final class ApiRegistrationService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $clientIp,
        private ApiTokenService $tokens
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function registerSendCode(ApiInput $input): array
    {
        ApiHelper::requireUserSystemEnabled($this->conf);
        $this->sendRegisterCode($input->text('email'));
        return ['sent' => true, 'expires_in' => 600];
    }

    public function sendRegisterCode(string $email): void
    {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            ApiHelper::fail('邮箱格式不正确', ApiCode::INVALID_PARAM->value);
        }
        $emailSender = EmailSender::fromDatabase($this->db);
        if (!$emailSender->isReady()) {
            ApiHelper::fail('邮件服务未启用', ApiCode::ERROR->value);
        }
        $emailVerify = EmailVerify::fromDatabase($this->db);
        if ($emailVerify->isEmailRegistered($email)) {
            ApiHelper::fail('该邮箱已被注册', ApiCode::ERROR->value);
        }
        $result = $emailVerify->sendCode($email, 'register');
        if (($result['code'] ?? ApiCode::ERROR->value) !== ApiCode::OK->value) {
            ApiHelper::fail((string) ($result['msg'] ?? '发送失败'), ApiCode::ERROR->value);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function registerUser(ApiInput $params): array
    {
        ApiHelper::requireUserSystemEnabled($this->conf);
        $emailSender = EmailSender::fromDatabase($this->db);
        $emailEnabled = $emailSender->isReady();
        $username = $params->text('username');
        $password = $params->string('password');
        $nickname = $params->text('nickname');
        $email = $params->text('email');
        $emailCode = $params->text('email_code');

        if ($username === '') {
            ApiHelper::fail('用户名不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (!preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username)) {
            ApiHelper::fail('用户名必须为 4-20 位字母、数字或下划线', ApiCode::INVALID_PARAM->value);
        }
        if ($password === '') {
            ApiHelper::fail('密码不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (strlen($password) < 6 || strlen($password) > 64) {
            ApiHelper::fail('密码长度需在 6-64 位之间', ApiCode::INVALID_PARAM->value);
        }
        if ($nickname === '') {
            $nickname = $username;
        }
        if (mb_strlen($nickname, 'UTF-8') > 20) {
            ApiHelper::fail('昵称不能超过 20 个字符', ApiCode::INVALID_PARAM->value);
        }
        if ($emailEnabled) {
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                ApiHelper::fail('请输入正确的邮箱地址', ApiCode::INVALID_PARAM->value);
            }
            $emailVerify = EmailVerify::fromDatabase($this->db);
            if ($emailVerify->isEmailRegistered($email)) {
                ApiHelper::fail('该邮箱已被注册', ApiCode::ERROR->value);
            }
            if ($emailCode === '') {
                ApiHelper::fail('请输入邮箱验证码', ApiCode::INVALID_PARAM->value);
            }
            $verifyResult = $emailVerify->verifyCode($email, $emailCode, 'register');
            if (($verifyResult['code'] ?? ApiCode::ERROR->value) !== ApiCode::OK->value) {
                ApiHelper::fail('验证码错误或已过期', ApiCode::ERROR->value);
            }
        } elseif ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                ApiHelper::fail('邮箱格式不正确', ApiCode::INVALID_PARAM->value);
            }
            $existsEmail = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_user WHERE email=:email', [':email' => $email]));
            if ($existsEmail > 0) {
                ApiHelper::fail('该邮箱已被使用', ApiCode::ERROR->value);
            }
        }

        $exists = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_user WHERE username=:username', [':username' => $username]));
        if ($exists > 0) {
            ApiHelper::fail('用户名已存在', ApiCode::ERROR->value);
        }

        $ok = $this->db->exec(
            'INSERT INTO pre_user (username,password,email,nickname,enable,regip,loginip,addtime,lasttime) VALUES (:username,:password,:email,:nickname,1,:regip,:loginip,NOW(),NOW())',
            [
                ':username' => $username,
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':email' => $email !== '' ? $email : null,
                ':nickname' => $nickname,
                ':regip' => $this->clientIp,
                ':loginip' => $this->clientIp,
            ]
        );
        if ($ok === false) {
            ApiHelper::fail('注册失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $newUid = intval($this->db->lastInsertId());
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $newUid]);
        if (!is_array($user)) {
            ApiHelper::fail('注册失败，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
        $issued = $this->tokens->issue($user);
        return [
            'uid' => $newUid,
            'username' => $username,
            'nickname' => $nickname,
            'token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
            'expires_in' => $issued['expires_in'],
        ];
    }
}
