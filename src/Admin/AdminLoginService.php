<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Admin\Input\AdminLoginInput;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Core\SessionToken;
use RainbowDrive\Core\Settings;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Security\LoginRateLimiter;
use RainbowDrive\Support\Security;

final class AdminLoginService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $passwordHash
    ) {
    }

    public function attempt(
        AdminLoginInput $input,
        SessionStoreInterface $session,
        string $clientIp,
        int $verifycode,
        bool $humanVerifyEnabled
    ): array {
        $user = $input->user;
        $pass = $input->pass;
        $code = $input->code;
        if (!LoginRateLimiter::isAllowed('admin', $clientIp, 6, 900)) {
            return ['status' => 'error', 'msg' => '登录尝试过多，请 15 分钟后重试！'];
        }
        if ($humanVerifyEnabled && !Security::humanVerifyVerify($input->humanVerifyPayload, 'admin_login')) {
            LoginRateLimiter::recordFailure('admin', $clientIp, 6, 900);
            return ['status' => 'error', 'msg' => '人机验证未通过，请重试！'];
        }
        if (!$session->has('pass_error')) {
            $session->set('pass_error', 0);
        }
        if ($verifycode === 1 && ($code === '' || strtolower($code) !== (string) $session->get('vc_code', ''))) {
            $session->remove('vc_code');
            return ['status' => 'error', 'msg' => '验证码错误！'];
        }
        if (intval($session->get('pass_error', 0)) > 5) {
            return ['status' => 'error', 'msg' => '用户名或密码不正确！'];
        }
        $storedUser = (string) ($this->conf['admin_user'] ?? '');
        $storedPassword = (string) ($this->conf['admin_pwd'] ?? '');
        $valid = false;
        if (hash_equals($storedUser, $user)) {
            if (Security::isPasswordHash($storedPassword)) {
                $valid = Security::verifyPasswordBcrypt($pass, $storedPassword);
            } else {
                $valid = hash_equals($storedPassword, $pass);
                if ($valid) {
                    $newHash = Security::hashPasswordBcrypt($pass);
                    $settings = new Settings($this->db);
                    $settings->set('admin_pwd', $newHash);
                    $storedPassword = $newHash;
                }
            }
        }
        if (!$valid) {
            LoginRateLimiter::recordFailure('admin', $clientIp, 6, 900);
            $session->set('pass_error', intval($session->get('pass_error', 0)) + 1);
            return ['status' => 'error', 'msg' => '用户名或密码不正确！'];
        }
        LoginRateLimiter::reset('admin', $clientIp, 6, 900);
        $session->set('pass_error', 0);
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        SessionToken::issueAdmin($storedUser, $storedPassword, $this->passwordHash, 7 * 86400);
        return ['status' => 'ok', 'msg' => '登陆管理中心成功！', 'redirect' => './'];
    }

    public function logout(): void
    {
        SessionToken::clearAdmin();
    }
}
