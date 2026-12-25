<?php

declare(strict_types=1);

/* 用户账号密码登录服务：负责限流、人机校验、自动解封、游客文件认领与会话签发。 */

namespace RainbowDrive\User;

use RainbowDrive\Core\App;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Core\SessionToken;
use RainbowDrive\User\Input\UserLoginInput;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\GuestSession;
use RainbowDrive\Security\LoginRateLimiter;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class UserLoginService
{
    private const REMEMBER_TTL = 2592000;
    private const DEFAULT_TTL = 86400;
    private const RATE_LIMIT = 10;
    private const RATE_WINDOW = 900;

    private UserAuthRepository $repo;
    private SessionStoreInterface $session;

    public function __construct(
        ConnectionInterface $db,
        private string $passwordHash,
        ?SessionStoreInterface $session = null
    ) {
        $this->repo = new UserAuthRepository($db);
        $this->session = $session ?? App::session();
    }

    public function handleLogin(UserLoginInput $input, string $clientIp): array
    {
        if (!Http::checkRefererHost()) {
            return ['code' => -1, 'msg' => '请求来源非法'];
        }
        $username = trim($input->username);
        $password = $input->password;
        if (!Security::csrfVerify()) {
            return ['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'];
        }
        if (!LoginRateLimiter::isAllowed('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW)) {
            return ['code' => -1, 'msg' => '登录尝试过多，请 15 分钟后重试', '_http_status' => 429];
        }
        if (Security::humanVerifyEnabled() && !Security::humanVerifyVerify($input->humanVerifyPayload, 'user_login')) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            return ['code' => -1, 'msg' => '人机验证未通过，请重试'];
        }
        if ($username === '' || $password === '') {
            return ['code' => -1, 'msg' => '请输入用户名和密码'];
        }
        $user = $this->repo->userByUsername($username);
        if ($user === null) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            return ['code' => -1, 'msg' => '用户名或密码错误'];
        }
        $enable = $user->enable;
        $banUntil = $user->banUntil;
        if ($enable === 0 && $banUntil !== null && strtotime($banUntil) <= time()) {
            $this->repo->clearBan($user->uid);
            $enable = 1;
            $banUntil = null;
        }
        if ($enable === 0) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            $banHint = $banUntil !== null ? '，解封时间：' . $banUntil : '';
            return ['code' => -1, 'msg' => '该账户已被封禁' . $banHint];
        }
        if (!password_verify($password, $user->passwordHash)) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            return ['code' => -1, 'msg' => '用户名或密码错误'];
        }

        LoginRateLimiter::reset('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
        $this->repo->updateUserLogin($user->uid, $clientIp);
        $this->claimGuestFiles($user->uid);
        $this->issueUserToken($user, $input->remember ? self::REMEMBER_TTL : self::DEFAULT_TTL);
        $this->session->remove('csrf_token');
        return ['code' => 0, 'msg' => '登录成功！', 'uid' => $user->uid, 'redirect' => 'disk.php'];
    }

    private function claimGuestFiles(int $uid): void
    {
        $guestIds = GuestSession::getGuestFileIds($this->session);
        $sessionIds = $this->sessionFileIds();
        $mergeIds = array_values(array_unique(array_merge($guestIds, $sessionIds)));
        $guestToken = GuestSession::getGuestToken($this->session);
        if ($mergeIds !== []) {
            $this->repo->claimFilesByIds($uid, $this->normalizeFileIds(array_reverse($mergeIds)));
        }
        if ($guestToken !== '') {
            $this->repo->claimFilesByGuestToken($uid, $guestToken);
        }
        GuestSession::setGuestFileIds([], $this->session);
    }

    /**
     * @return list<mixed>
     */
    private function sessionFileIds(): array
    {
        $ids = $this->session->get('fileids', []);
        return is_array($ids) ? array_values($ids) : [];
    }

    /**
     * @param list<mixed> $ids
     * @return list<int>
     */
    private function normalizeFileIds(array $ids): array
    {
        $clean = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        return count($clean) > 200 ? array_splice($clean, 0, 200) : $clean;
    }

    private function issueUserToken(UserRecord $user, int $ttl): void
    {
        SessionToken::issueUser(
            $user->uid,
            $user->username,
            $user->passwordHash,
            $this->passwordHash,
            $ttl
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
