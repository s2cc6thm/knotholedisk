<?php

declare(strict_types=1);

/* 第三方快捷登录（QQ/微信）发起与回调编排服务，通过 SessionStoreInterface 隔离会话状态。 */

namespace RainbowDrive\User;

use RainbowDrive\Core\App;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\User\Input\OAuthCallbackInput;
use RainbowDrive\User\OAuth\OAuthAccountLinker;
use RainbowDrive\User\OAuth\OAuthProfileClient;
use RainbowDrive\User\OAuth\OAuthStateService;

final class UserOAuthService
{
    private OAuthStateService $state;
    private OAuthProfileClient $profiles;
    private OAuthAccountLinker $accounts;
    private string $siteUrl;

    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        ConnectionInterface $db,
        array $conf,
        string $siteUrl,
        string $passwordHash,
        ?SessionStoreInterface $session = null
    ) {
        $store = $session ?? App::session();
        $this->siteUrl = $siteUrl;
        $this->state = new OAuthStateService($store);
        $this->profiles = new OAuthProfileClient($conf, $siteUrl, $store);
        $this->accounts = new OAuthAccountLinker(
            new UserAuthRepository($db),
            $store,
            $conf,
            $passwordHash,
            $this->state
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function connect(string $type, ?string $bindMode, ?string $flow): array
    {
        if ($type === '') {
            return ['code' => -1, 'msg' => 'no type'];
        }
        if (!$this->state->supports($type)) {
            return ['code' => -1, 'msg' => 'no valid type'];
        }
        if ($flow !== null && !in_array($flow, ['quick_register'], true)) {
            return ['code' => -1, 'msg' => 'no valid flow'];
        }
        if (!$this->profiles->isConfigured()) {
            return ['code' => -1, 'msg' => '未配置好快捷登录接口信息'];
        }

        $state = bin2hex(random_bytes(16));
        $callback = $this->siteUrl . 'login.php?type=' . $type;
        $this->state->persist($type, $state, $bindMode, $flow);

        $res = $this->profiles->login($type, $callback, $state);
        if (isset($res['code']) && intval($res['code']) === 0) {
            return ['code' => 0, 'url' => (string) ($res['url'] ?? '')];
        }
        if (isset($res['code'])) {
            return ['code' => -1, 'msg' => (string) ($res['msg'] ?? '')];
        }
        return ['code' => -1, 'msg' => '快捷登录接口返回未知格式'];
    }

    public function handleCallback(OAuthCallbackInput $input, int $authUid): array
    {
        $ctx = $this->state->callbackContext();
        if (!$this->state->verifyCallbackState($input, $ctx)) {
            return ['action' => 'sysmsg', 'message' => '<h2>The state does not match. You may be a victim of CSRF.</h2>'];
        }

        $type = $this->state->resolveType($input, $ctx);
        $typename = $this->state->label($type);
        $bindMode = $this->state->resolveContextValue($ctx, 'bind_mode', 'bind_mode');
        $oauthFlow = $this->state->resolveContextValue($ctx, 'flow', 'Oauth_flow');
        $code = $input->code;

        $profile = $this->profiles->fetchProfile($code, $typename);
        if (isset($profile['error'])) {
            return ['action' => 'sysmsg', 'message' => (string) $profile['error']];
        }

        if ($bindMode === 'bind') {
            return $this->accounts->bind($authUid, $type, $typename, (string) $profile['openid'], (string) $profile['faceimg']);
        }
        if ($oauthFlow === 'quick_register') {
            return $this->accounts->quickRegister($type, (string) $profile['openid'], (string) $profile['nickname'], (string) $profile['faceimg']);
        }
        return $this->accounts->autoLogin($type, (string) $profile['openid'], (string) $profile['nickname'], (string) $profile['faceimg']);
    }
}
