<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Admin\Input\AdminLoginInput;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Core\SessionToken;
use KnotholeDisk\Security\LoginRateLimiter;
use KnotholeDisk\Support\Security;

final class AdminLoginService
{
    public function __construct(
        private array $conf,
        private string $passwordHash
    ) {
    }

    public function attempt(
        AdminLoginInput $input,
        SessionStoreInterface $session,
        string $clientIp,
        int $verifycode = 0,
        bool $humanVerifyEnabled = false
    ): array {
        $user = $input->user;
        $pass = $input->pass;
        if (!LoginRateLimiter::isAllowed('admin', $clientIp, 6, 900)) {
            return ['status' => 'error', 'msg' => '登录尝试过多，请 15 分钟后重试！'];
        }
        if ($humanVerifyEnabled && !Security::humanVerifyVerify($input->humanVerifyPayload, 'admin_login')) {
            LoginRateLimiter::recordFailure('admin', $clientIp, 6, 900);
            return ['status' => 'error', 'msg' => '人机验证未通过，请重试！'];
        }
        $storedUser = (string) ($this->conf['admin_user'] ?? '');
        $storedPassword = (string) ($this->conf['admin_pwd'] ?? '');
        $valid = hash_equals($storedUser, $user)
            && Security::isPasswordHash($storedPassword)
            && Security::verifyPasswordBcrypt($pass, $storedPassword);
        if (!$valid) {
            LoginRateLimiter::recordFailure('admin', $clientIp, 6, 900);
            return ['status' => 'error', 'msg' => '用户名或密码不正确！'];
        }
        LoginRateLimiter::reset('admin', $clientIp, 6, 900);
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        SessionToken::issueAdmin($storedUser, $storedPassword, $this->passwordHash, 7 * 86400);
        return ['status' => 'ok', 'msg' => '登录管理中心成功！', 'redirect' => './'];
    }

    public function logout(): void
    {
        SessionToken::clearAdmin();
    }
}
