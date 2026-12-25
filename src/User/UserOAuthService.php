<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Core\SessionToken;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\GuestSession;
use RainbowDrive\Security\OauthClient;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class UserOAuthService
{
    private const OAUTH_TTL = 2592000;

    private UserAuthRepository $repo;

    public function __construct(
        ConnectionInterface $db,
        private array $conf,
        private string $siteUrl,
        private string $passwordHash
    ) {
        $this->repo = new UserAuthRepository($db);
    }

    public function connect(string $type, ?string $bindMode, ?string $flow): array
    {
        if ($type === '') {
            return ['code' => -1, 'msg' => 'no type'];
        }
        if (!in_array($type, ['qq', 'wx'], true)) {
            return ['code' => -1, 'msg' => 'no valid type'];
        }
        if ($flow !== null && !in_array($flow, ['quick_register'], true)) {
            return ['code' => -1, 'msg' => 'no valid flow'];
        }
        $apiUrl = (string) ($this->conf['login_apiurl'] ?? '');
        $appId = (string) ($this->conf['login_appid'] ?? '');
        $appKey = (string) ($this->conf['login_appkey'] ?? '');
        if (empty($apiUrl) || empty($appId) || empty($appKey)) {
            return ['code' => -1, 'msg' => '未配置好快捷登录接口信息'];
        }
        $state = bin2hex(random_bytes(16));
        $callback = $this->siteUrl . 'login.php?type=' . $type;
        $ctx = [
            'state' => $state,
            'type' => $type,
            'bind_mode' => $bindMode,
            'flow' => $flow,
            'return' => $bindMode === 'bind' ? 'user_center.php' : './',
            'ts' => time(),
        ];
        $ctxToken = Security::authcode(
            (string) json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'ENCODE',
            SYS_KEY,
            600
        );
        setcookie('clogin_ctx', $ctxToken, [
            'expires' => time() + 600,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_SESSION['bind_mode'] = $bindMode;
        $_SESSION['Oauth_type'] = $type;
        $_SESSION['Oauth_state'] = $state;
        if ($flow === 'quick_register') {
            $_SESSION['Oauth_flow'] = 'quick_register';
        } else {
            unset($_SESSION['Oauth_flow']);
        }
        $client = new OauthClient($apiUrl, $appId, $appKey, $this->siteUrl);
        $res = $client->login($type, $callback, $state);
        if (isset($res['code']) && intval($res['code']) === 0) {
            return ['code' => 0, 'url' => (string) ($res['url'] ?? '')];
        }
        if (isset($res['code'])) {
            return ['code' => -1, 'msg' => (string) ($res['msg'] ?? '')];
        }
        return ['code' => -1, 'msg' => '快捷登录接口返回未知格式'];
    }

    public function handleCallback(array $query, int $authUid): array
    {
        $ctx = $this->callbackContext();
        $state = $query['state'] ?? null;
        $stateExpected = null;
        if (is_array($ctx) && isset($ctx['state']) && is_string($ctx['state'])) {
            $stateExpected = $ctx['state'];
        } elseif (isset($_SESSION['Oauth_state']) && is_string($_SESSION['Oauth_state'])) {
            $stateExpected = $_SESSION['Oauth_state'];
        }
        if ($stateExpected === null || !is_string($state) || $state !== $stateExpected) {
            return ['action' => 'sysmsg', 'message' => '<h2>The state does not match. You may be a victim of CSRF.</h2>'];
        }
        $type = $this->resolveOauthType($query, $ctx);
        $typename = $type === 'wx' ? '微信' : 'QQ';
        $bindMode = $this->resolveContextValue($ctx, 'bind_mode', 'bind_mode');
        $oauthFlow = $this->resolveContextValue($ctx, 'flow', 'Oauth_flow');
        $apiUrl = (string) ($this->conf['login_apiurl'] ?? '');
        $appId = (string) ($this->conf['login_appid'] ?? '');
        $appKey = (string) ($this->conf['login_appkey'] ?? '');
        $client = new OauthClient($apiUrl, $appId, $appKey, $this->siteUrl);
        $code = isset($query['code']) && is_string($query['code']) ? $query['code'] : '';
        $arr = $client->callback($code);
        if (isset($arr['code']) && intval($arr['code']) === 0) {
            $openid = $arr['social_uid'] ?? null;
            if (!is_string($openid) || $openid === '') {
                return ['action' => 'sysmsg', 'message' => '获取' . $typename . '账号标识失败'];
            }
            $nickname = trim((string) ($arr['nickname'] ?? ''));
            if ($nickname === '' || $nickname === '-') {
                $nickname = $typename . '用户';
            }
            $faceimg = (string) ($arr['faceimg'] ?? '');
        } elseif (isset($arr['code'])) {
            $errcode = htmlspecialchars((string) ($arr['errcode'] ?? ''), ENT_QUOTES, 'UTF-8');
            $msg = htmlspecialchars((string) ($arr['msg'] ?? ''), ENT_QUOTES, 'UTF-8');
            return ['action' => 'sysmsg', 'message' => '<h3>error:</h3>' . $errcode . '<h3>msg  :</h3>' . $msg];
        } else {
            return ['action' => 'sysmsg', 'message' => '获取登录数据失败'];
        }
        if ($bindMode === 'bind' && $authUid > 0) {
            if ($this->repo->socialOpenIdExists($type, $openid)) {
                return ['action' => 'sysmsg', 'message' => '该' . $typename . '账号已被其他用户绑定'];
            }
            $this->repo->bindSocial($authUid, $type, $openid, $faceimg);
            $this->clearOauthState();
            return ['action' => 'toast', 'message' => $typename . '账号绑定成功！', 'redirect' => 'user_center.php', 'icon' => 1];
        }
        if ($bindMode === 'bind') {
            $this->clearOauthState();
            return ['action' => 'sysmsg', 'message' => '登录状态已失效，请先登录后再发起绑定。'];
        }
        $siteTitleRaw = (string) ($this->conf['title'] ?? '树洞网盘');
        if ($oauthFlow === 'quick_register') {
            $this->clearOauthState();
            $username = $this->generateOauthUsername($type, $openid);
            $password = substr(md5($openid . time()), 0, 8);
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
        $userRow = $this->repo->userByOpenId($type, $openid);
        if (!is_array($userRow)) {
            $this->clearOauthState();
            $username = $this->generateOauthUsername($type, $openid);
            $password = substr(md5($openid . time()), 0, 8);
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
            $userRow = ['uid' => $newId, 'username' => $username, 'password' => $passwordHash, 'enable' => 1];
        }
        if (intval($userRow['enable'] ?? 0) === 0) {
            return ['action' => 'sysmsg', 'message' => '当前用户已被禁止登录'];
        }
        $uid = intval($userRow['uid']);
        $this->repo->updateUserLogin($uid, Http::realIp());
        $guestToken = GuestSession::getGuestToken();
        $sessionIds = $this->sessionFileIds();
        if ($sessionIds !== []) {
            $this->repo->claimFilesByIds($uid, $this->normalizeFileIds(array_reverse($sessionIds)));
        }
        if ($guestToken !== '') {
            $this->repo->claimFilesByGuestToken($uid, $guestToken);
        }
        $guestIds = GuestSession::getGuestFileIds();
        if ($guestIds !== []) {
            $this->repo->claimFilesByIds($uid, $this->normalizeFileIds($guestIds));
            GuestSession::setGuestFileIds([]);
        }
        SessionToken::issueUser(
            $uid,
            (string) ($userRow['username'] ?? ''),
            (string) ($userRow['password'] ?? ''),
            $this->passwordHash,
            self::OAUTH_TTL
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $this->clearOauthState();
        return ['action' => 'redirect', 'location' => 'disk.php'];
    }

    private function callbackContext(): ?array
    {
        $rawCookie = $_COOKIE['clogin_ctx'] ?? null;
        if (!is_string($rawCookie) || $rawCookie === '') {
            return null;
        }
        $ctxRaw = Security::authcode($rawCookie, 'DECODE', SYS_KEY);
        if ($ctxRaw === '') {
            return null;
        }
        $decoded = json_decode($ctxRaw, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function resolveOauthType(array $query, ?array $ctx): string
    {
        if (isset($query['type']) && is_string($query['type']) && in_array($query['type'], ['qq', 'wx'], true)) {
            return $query['type'];
        }
        if (is_array($ctx) && isset($ctx['type']) && is_string($ctx['type']) && in_array($ctx['type'], ['qq', 'wx'], true)) {
            return $ctx['type'];
        }
        if (isset($_SESSION['Oauth_type']) && is_string($_SESSION['Oauth_type']) && in_array($_SESSION['Oauth_type'], ['qq', 'wx'], true)) {
            return $_SESSION['Oauth_type'];
        }
        return 'qq';
    }

    private function resolveContextValue(?array $ctx, string $ctxKey, string $sessionKey): ?string
    {
        if (is_array($ctx) && isset($ctx[$ctxKey]) && is_string($ctx[$ctxKey])) {
            return $ctx[$ctxKey];
        }
        if (isset($_SESSION[$sessionKey]) && is_string($_SESSION[$sessionKey])) {
            return $_SESSION[$sessionKey];
        }
        return null;
    }

    private function generateOauthUsername(string $type, string $openid): string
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

    private function clearOauthState(): void
    {
        setcookie('clogin_ctx', '', [
            'expires' => time() - 1,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_SESSION['bind_mode'], $_SESSION['Oauth_flow'], $_SESSION['Oauth_type'], $_SESSION['Oauth_state']);
    }
}
