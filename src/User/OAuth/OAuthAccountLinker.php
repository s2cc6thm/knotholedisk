<?php

declare(strict_types=1);

namespace KnotholeDisk\User\OAuth;

use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Core\SessionToken;
use KnotholeDisk\File\GuestSession;
use KnotholeDisk\Support\Http;
use KnotholeDisk\User\UserAuthRepository;

final class OAuthAccountLinker
{
    private const OAUTH_TTL = 2592000;

    public function __construct(
        private UserAuthRepository $repo,
        private SessionStoreInterface $session,
        private array $conf,
        private string $passwordHash,
        private OAuthStateService $state,
        private string $systemKey
    ) {
    }

    public function bind(int $authUid, string $type, string $typename, string $openid, string $faceimg): array
    {
        if ($authUid <= 0) {
            $this->state->clear();
            return ['action' => 'sysmsg', 'message' => '登录状态已失效，请先登录后再发起绑定。'];
        }
        if ($this->repo->socialOpenIdExists($type, $openid)) {
            return ['action' => 'sysmsg', 'message' => '该' . $typename . '账号已被其他用户绑定'];
        }
        $this->repo->bindSocial($authUid, $type, $openid, $faceimg);
        $this->state->clear();
        return ['action' => 'toast', 'message' => $typename . '账号绑定成功！', 'redirect' => 'user_center.php', 'icon' => 1];
    }

    public function quickRegister(string $type, string $openid, string $nickname, string $faceimg): array
    {
        $this->state->clear();
        $siteTitleRaw = (string) ($this->conf['title'] ?? '树洞网盘');
        $username = $this->generateUsername($type, $openid);
        $password = $this->temporaryPassword($openid);
        $newId = $this->repo->createQuickUser(
            $username,
            password_hash($password, PASSWORD_DEFAULT),
            $nickname,
            $openid,
            $type === 'wx',
            $faceimg,
            Http::realIp()
        );
        if ($newId <= 0) {
            return ['action' => 'sysmsg', 'message' => '快速注册失败，请稍后重试'];
        }
        return [
            'action' => 'quick_register',
            'username' => $username,
            'password' => $password,
            'title' => '注册成功 - ' . $siteTitleRaw,
        ];
    }

    public function autoLogin(string $type, string $openid, string $nickname, string $faceimg): array
    {
        $user = $this->repo->userByOpenId($type, $openid);
        if ($user === null) {
            $this->state->clear();
            $username = $this->generateUsername($type, $openid);
            $password = $this->temporaryPassword($openid);
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $newId = $this->repo->createQuickUser(
                $username,
                $passwordHash,
                $nickname,
                $openid,
                $type === 'wx',
                $faceimg,
                Http::realIp()
            );
            if ($newId <= 0) {
                return ['action' => 'sysmsg', 'message' => '自动注册失败，请稍后重试'];
            }
            $uid = $newId;
            $loginUsername = $username;
            $loginPasswordHash = $passwordHash;
        } else {
            if ($user->enable === 0) {
                return ['action' => 'sysmsg', 'message' => '当前用户已被禁止登录'];
            }
            $uid = $user->uid;
            $loginUsername = $user->username;
            $loginPasswordHash = $user->passwordHash;
        }

        $this->repo->updateUserLogin($uid, Http::realIp());
        $this->claimGuestFiles($uid);
        SessionToken::issueUser(
            $uid,
            $loginUsername,
            $loginPasswordHash,
            $this->passwordHash,
            self::OAUTH_TTL
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $this->state->clear();
        return ['action' => 'redirect', 'location' => 'disk.php'];
    }

    private function temporaryPassword(string $openid): string
    {
        return substr(md5($openid . time()), 0, 8);
    }

    private function generateUsername(string $type, string $openid): string
    {
        $base = $type . '_' . substr($openid, -8);
        $username = $base;
        $counter = 1;
        while ($this->repo->usernameExists($username)) {
            $username = $base . $counter;
            $counter++;
        }
        return $username;
    }

    private function claimGuestFiles(int $uid): void
    {
        $guestToken = GuestSession::getGuestToken($this->session);
        $sessionIds = $this->sessionFileIds();
        if ($sessionIds !== []) {
            $this->repo->claimFilesByIds($uid, $this->normalizeFileIds(array_reverse($sessionIds)));
        }
        if ($guestToken !== '') {
            $this->repo->claimFilesByGuestToken($uid, $guestToken);
        }
        $guestIds = GuestSession::getGuestFileIds($this->session, $this->systemKey);
        if ($guestIds !== []) {
            $this->repo->claimFilesByIds($uid, $this->normalizeFileIds($guestIds));
            GuestSession::setGuestFileIds([], $this->session, $this->systemKey);
        }
    }

    private function sessionFileIds(): array
    {
        $ids = $this->session->get('fileids', []);
        return is_array($ids) ? array_values($ids) : [];
    }

    private function normalizeFileIds(array $ids): array
    {
        $clean = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        return count($clean) > 200 ? array_splice($clean, 0, 200) : $clean;
    }
}
