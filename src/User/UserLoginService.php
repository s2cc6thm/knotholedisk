<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Core\SessionToken;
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

    public function __construct(
        ConnectionInterface $db,
        private string $passwordHash
    ) {
        $this->repo = new UserAuthRepository($db);
    }

    public function handleLogin(array $post, string $clientIp): array
    {
        if (!Http::checkRefererHost()) {
            return ['code' => -1, 'msg' => '请求来源非法'];
        }
        $username = trim((string) ($post['username'] ?? ''));
        $password = (string) ($post['password'] ?? '');
        $remember = isset($post['remember']);
        if (!Security::csrfVerify()) {
            return ['code' => -1, 'msg' => '请求验证失败，请刷新页面重试'];
        }
        if (!LoginRateLimiter::isAllowed('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW)) {
            return ['code' => -1, 'msg' => '登录尝试过多，请 15 分钟后重试', '_http_status' => 429];
        }
        if (Security::humanVerifyEnabled() && !Security::humanVerifyVerify(Security::humanVerifyReadPayload($post), 'user_login')) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            return ['code' => -1, 'msg' => '人机验证未通过，请重试'];
        }
        if ($username === '' || $password === '') {
            return ['code' => -1, 'msg' => '请输入用户名和密码'];
        }
        $userRow = $this->repo->userByUsername($username);
        if (!is_array($userRow)) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            return ['code' => -1, 'msg' => '用户名或密码错误'];
        }
        if (intval($userRow['enable'] ?? 0) === 0 && !empty($userRow['ban_until']) && strtotime((string) $userRow['ban_until']) <= time()) {
            $this->repo->clearBan(intval($userRow['uid']));
            $userRow['enable'] = 1;
            $userRow['ban_until'] = null;
        }
        if (intval($userRow['enable'] ?? 0) === 0) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            $banHint = !empty($userRow['ban_until']) ? '，解封时间：' . (string) $userRow['ban_until'] : '';
            return ['code' => -1, 'msg' => '该账户已被封禁' . $banHint];
        }
        if (!password_verify($password, (string) ($userRow['password'] ?? ''))) {
            LoginRateLimiter::recordFailure('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
            return ['code' => -1, 'msg' => '用户名或密码错误'];
        }
        LoginRateLimiter::reset('user', $clientIp, self::RATE_LIMIT, self::RATE_WINDOW);
        $uid = intval($userRow['uid']);
        $this->repo->updateUserLogin($uid, $clientIp);
        $guestIds = GuestSession::getGuestFileIds();
        $sessionIds = $this->sessionFileIds();
        $mergeIds = array_values(array_unique(array_merge($guestIds, $sessionIds)));
        $guestToken = GuestSession::getGuestToken();
        if ($mergeIds !== []) {
            $this->repo->claimFilesByIds($uid, $this->normalizeFileIds(array_reverse($mergeIds)));
        }
        if ($guestToken !== '') {
            $this->repo->claimFilesByGuestToken($uid, $guestToken);
        }
        GuestSession::setGuestFileIds([]);
        $this->issueUserToken($userRow, $remember ? self::REMEMBER_TTL : self::DEFAULT_TTL);
        unset($_SESSION['csrf_token']);
        return ['code' => 0, 'msg' => '登录成功！', 'uid' => $uid, 'redirect' => 'disk.php'];
    }

    private function sessionFileIds(): array
    {
        if (!isset($_SESSION['fileids']) || !is_array($_SESSION['fileids']) || count($_SESSION['fileids']) === 0) {
            return [];
        }
        return $_SESSION['fileids'];
    }

    private function normalizeFileIds(array $ids): array
    {
        $clean = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        return count($clean) > 200 ? array_splice($clean, 0, 200) : $clean;
    }

    private function issueUserToken(array $userRow, int $ttl): void
    {
        SessionToken::issueUser(
            intval($userRow['uid'] ?? 0),
            (string) ($userRow['username'] ?? ''),
            (string) ($userRow['password'] ?? ''),
            $this->passwordHash,
            $ttl
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
