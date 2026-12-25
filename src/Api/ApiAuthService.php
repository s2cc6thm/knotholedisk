<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\AuthContext;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Mail\EmailSender;
use RainbowDrive\Mail\EmailVerify;
use RainbowDrive\Security\LoginRateLimiter;
use RainbowDrive\Support\Security;

final class ApiAuthService
{
    private const CODE_LOGIN_BLOCKED = -8;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $clientIp
    ) {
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

    public function updateAccount(int $uid, array $params): array
    {
        $nickname = trim((string) ($params['nickname'] ?? ''));
        $email = trim((string) ($params['email'] ?? ''));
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

    public function changePassword(int $uid, array $params): array
    {
        $old = (string) ($params['old_password'] ?? '');
        $new = (string) ($params['new_password'] ?? '');
        $confirm = (string) ($params['confirm_password'] ?? '');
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

    public function authenticate(): array
    {
        $header = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '')));
        if ($header === '' || stripos($header, 'Bearer ') !== 0) {
            ApiHelper::fail('缺少 Authorization: Bearer 令牌', ApiCode::UNAUTHORIZED->value);
        }
        $token = trim(substr($header, 7));
        if ($token === '') {
            ApiHelper::fail('令牌不能为空', ApiCode::UNAUTHORIZED->value);
        }
        $decoded = Security::authcode($token, 'DECODE', SYS_KEY);
        if ($decoded === '') {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $parts = explode("\t", $decoded);
        if (count($parts) < 3) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $tokenUid = intval($parts[0]);
        $tokenSid = (string) $parts[1];
        $tokenExpire = intval($parts[2]);
        if ($tokenUid <= 0 || $tokenExpire <= time()) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $tokenUid]);
        if (!is_array($user)) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        $expected = md5((string) $user['username'] . (string) $user['password'] . $this->passwordHash());
        if (!hash_equals($expected, $tokenSid)) {
            ApiHelper::fail('Token 无效或已过期，请重新登录', ApiCode::UNAUTHORIZED->value);
        }
        if (intval($user['enable']) !== 1) {
            ApiHelper::fail('账号已被禁用', ApiCode::NO_ACTION->value);
        }
        AuthContext::setCurrent(new AuthContext(false, true, intval($user['uid']), $user, ''));
        return $user;
    }

    public function registerUser(array $params): array
    {
        ApiHelper::requireUserSystemEnabled($this->conf);
        $emailSender = EmailSender::fromDatabase($this->db);
        $emailEnabled = $emailSender->isReady();
        $username = trim((string) ($params['username'] ?? ''));
        $password = (string) ($params['password'] ?? '');
        $nickname = trim((string) ($params['nickname'] ?? ''));
        $email = trim((string) ($params['email'] ?? ''));
        $emailCode = trim((string) ($params['email_code'] ?? ''));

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
        $issued = $this->issueToken($user);
        return [
            'uid' => $newUid,
            'username' => $username,
            'nickname' => $nickname,
            'token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
            'expires_in' => $issued['expires_in'],
        ];
    }

    public function loginUser(array $params): array
    {
        ApiHelper::requireUserSystemEnabled($this->conf);
        $username = trim((string) ($params['username'] ?? ''));
        $password = (string) ($params['password'] ?? '');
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
        $issued = $this->issueToken($user);
        return [
            'token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
            'expires_in' => $issued['expires_in'],
            'user' => ApiHelper::publicUser($user),
        ];
    }

    private function issueToken(array $user): array
    {
        $expire = time() + 2592000;
        $sid = md5((string) $user['username'] . (string) $user['password'] . $this->passwordHash());
        $token = Security::authcode(intval($user['uid']) . "\t" . $sid . "\t" . $expire, 'ENCODE', SYS_KEY);
        return ['token' => $token, 'expires_at' => $expire, 'expires_in' => 2592000];
    }

    private function passwordHash(): string
    {
        return (string) ($this->conf['syskey'] ?? '!@#%!s!0');
    }
}
