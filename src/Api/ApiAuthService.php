<?php

declare(strict_types=1);

/* API 认证与账号管理服务：编排令牌校验、注册委派、登录限流与资料/密码维护。 */

namespace RainbowDrive\Api;

use RainbowDrive\Api\Auth\ApiRegistrationService;
use RainbowDrive\Api\Auth\ApiTokenService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\AuthContext;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Security\LoginRateLimiter;

final class ApiAuthService
{
    private const CODE_LOGIN_BLOCKED = -8;

    private ApiTokenService $tokens;
    private ApiRegistrationService $registration;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $clientIp
    ) {
        $this->tokens = new ApiTokenService($db, $conf);
        $this->registration = new ApiRegistrationService($db, $conf, $clientIp, $this->tokens);
    }

    public function registerSendCode(ApiInput $input): array
    {
        return $this->registration->registerSendCode($input);
    }

    public function sendRegisterCode(string $email): void
    {
        $this->registration->sendRegisterCode($email);
    }

    public function updateAccount(int $uid, ApiInput $params): array
    {
        $nickname = $params->text('nickname');
        $email = $params->text('email');
        if ($nickname === '') {
            ApiHelper::fail('昵称不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($nickname, 'UTF-8') > 20) {
            ApiHelper::fail('昵称不能超过 20 个字符', ApiCode::INVALID_PARAM->value);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            ApiHelper::fail('邮箱格式不正确', ApiCode::INVALID_PARAM->value);
        }
        $user = $this->db->getRow('SELECT email FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if ($email !== '' && $email !== (string) ($user['email'] ?? '')) {
            $exists = intval($this->db->getColumn('SELECT COUNT(*) FROM pre_user WHERE email=:email AND uid!=:uid', [':email' => $email, ':uid' => $uid]));
            if ($exists > 0) {
                ApiHelper::fail('邮箱已被其他用户使用', ApiCode::ERROR->value);
            }
        }
        $ok = $this->db->exec(
            'UPDATE pre_user SET nickname=:nickname, email=:email WHERE uid=:uid',
            [':nickname' => $nickname, ':email' => $email !== '' ? $email : null, ':uid' => $uid]
        );
        if ($ok === false) {
            ApiHelper::fail('更新失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['nickname' => $nickname, 'email' => $email];
    }

    public function changePassword(int $uid, ApiInput $params): array
    {
        $old = $params->string('old_password');
        $new = $params->string('new_password');
        $confirm = $params->string('confirm_password');
        if ($old === '' || $new === '' || $confirm === '') {
            ApiHelper::fail('请填写完整的密码信息', ApiCode::INVALID_PARAM->value);
        }
        $user = $this->db->getRow('SELECT password FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
        if (!is_array($user) || !password_verify($old, (string) $user['password'])) {
            ApiHelper::fail('原密码错误', ApiCode::ERROR->value);
        }
        if (strlen($new) < 6 || strlen($new) > 64) {
            ApiHelper::fail('新密码长度需在 6-64 位之间', ApiCode::INVALID_PARAM->value);
        }
        if ($new !== $confirm) {
            ApiHelper::fail('两次输入的新密码不一致', ApiCode::INVALID_PARAM->value);
        }
        $ok = $this->db->exec(
            'UPDATE pre_user SET password=:password WHERE uid=:uid',
            [':password' => password_hash($new, PASSWORD_DEFAULT), ':uid' => $uid]
        );
        if ($ok === false) {
            ApiHelper::fail('密码修改失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['changed' => true, 'relogin_required' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public function authenticate(?string $authorizationHeader = null): array
    {
        $user = $this->tokens->authenticate($authorizationHeader);
        AuthContext::setCurrent(new AuthContext(false, true, intval($user['uid']), $user, ''));
        return $user;
    }

    public function registerUser(ApiInput $params): array
    {
        return $this->registration->registerUser($params);
    }

    public function loginUser(ApiInput $params): array
    {
        ApiHelper::requireUserSystemEnabled($this->conf);
        $username = $params->text('username');
        $password = $params->string('password');
        if ($username === '' || $password === '') {
            ApiHelper::fail('用户名和密码不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (!LoginRateLimiter::isAllowed('user', $this->clientIp, 10, 900)) {
            ApiHelper::fail('登录尝试过多，请 15 分钟后重试', self::CODE_LOGIN_BLOCKED);
        }
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE username=:username LIMIT 1', [':username' => $username]);
        if (!is_array($user) || !password_verify($password, (string) $user['password'])) {
            LoginRateLimiter::recordFailure('user', $this->clientIp, 10, 900);
            ApiHelper::fail('用户名或密码错误', ApiCode::ERROR->value);
        }
        if (intval($user['enable']) !== 1) {
            LoginRateLimiter::recordFailure('user', $this->clientIp, 10, 900);
            ApiHelper::fail('账号已被禁用', ApiCode::NO_ACTION->value);
        }
        LoginRateLimiter::reset('user', $this->clientIp, 10, 900);
        $this->db->exec(
            'UPDATE pre_user SET loginip=:loginip, login_count=login_count+1, lasttime=NOW() WHERE uid=:uid',
            [':loginip' => $this->clientIp, ':uid' => intval($user['uid'])]
        );
        $issued = $this->tokens->issue($user);
        return [
            'token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
            'expires_in' => $issued['expires_in'],
            'user' => ApiHelper::publicUser($user),
        ];
    }
}
