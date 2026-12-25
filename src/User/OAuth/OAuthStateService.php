<?php

declare(strict_types=1);

/* OAuth 回调状态与流程上下文服务：负责 state 持久化/校验、平台元数据与回调参数解析。 */

namespace RainbowDrive\User\OAuth;

use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\User\Input\OAuthCallbackInput;

final class OAuthStateService
{
    private const PROVIDERS = [
        'qq' => 'QQ',
        'wx' => '微信',
    ];

    public function __construct(private SessionStoreInterface $session)
    {
    }

    public function supports(string $type): bool
    {
        return array_key_exists($type, self::PROVIDERS);
    }

    public function label(string $type): string
    {
        return self::PROVIDERS[$type] ?? 'QQ';
    }

    public function persist(string $type, string $state, ?string $bindMode, ?string $flow): void
    {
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
        $this->session->setCookie('clogin_ctx', $ctxToken, [
            'expires' => time() + 600,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $this->session->set('bind_mode', $bindMode);
        $this->session->set('Oauth_type', $type);
        $this->session->set('Oauth_state', $state);
        if ($flow === 'quick_register') {
            $this->session->set('Oauth_flow', 'quick_register');
        } else {
            $this->session->remove('Oauth_flow');
        }
    }

    public function clear(): void
    {
        $this->session->setCookie('clogin_ctx', '', [
            'expires' => time() - 1,
            'path' => '/',
            'secure' => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $this->session->remove('bind_mode');
        $this->session->remove('Oauth_flow');
        $this->session->remove('Oauth_type');
        $this->session->remove('Oauth_state');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function callbackContext(): ?array
    {
        $rawCookie = $this->session->getCookie('clogin_ctx');
        if ($rawCookie === null || $rawCookie === '') {
            return null;
        }
        $ctxRaw = Security::authcode($rawCookie, 'DECODE', SYS_KEY);
        if ($ctxRaw === '') {
            return null;
        }
        $decoded = json_decode($ctxRaw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed>|null $ctx
     */
    public function verifyCallbackState(OAuthCallbackInput $input, ?array $ctx): bool
    {
        $state = $input->state;
        $stateExpected = null;
        if (is_array($ctx) && isset($ctx['state']) && is_string($ctx['state'])) {
            $stateExpected = $ctx['state'];
        } else {
            $sessionState = $this->session->get('Oauth_state');
            if (is_string($sessionState)) {
                $stateExpected = $sessionState;
            }
        }
        return $stateExpected !== null && is_string($state) && hash_equals($stateExpected, $state);
    }

    /**
     * @param array<string, mixed>|null $ctx
     */
    public function resolveType(OAuthCallbackInput $input, ?array $ctx): string
    {
        if ($input->type !== null && $this->supports($input->type)) {
            return $input->type;
        }
        if (is_array($ctx) && isset($ctx['type']) && is_string($ctx['type']) && $this->supports($ctx['type'])) {
            return $ctx['type'];
        }
        $sessionType = $this->session->get('Oauth_type');
        if (is_string($sessionType) && $this->supports($sessionType)) {
            return $sessionType;
        }
        return 'qq';
    }

    /**
     * @param array<string, mixed>|null $ctx
     */
    public function resolveContextValue(?array $ctx, string $ctxKey, string $sessionKey): ?string
    {
        if (is_array($ctx) && isset($ctx[$ctxKey]) && is_string($ctx[$ctxKey])) {
            return $ctx[$ctxKey];
        }
        $sessionVal = $this->session->get($sessionKey);
        return is_string($sessionVal) ? $sessionVal : null;
    }
}
