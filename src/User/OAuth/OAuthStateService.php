<?php

declare(strict_types=1);

namespace KnotholeDisk\User\OAuth;

use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\User\Input\OAuthCallbackInput;

final class OAuthStateService
{
    private const PROVIDERS = [
        'qq' => 'QQ',
        'wx' => '微信',
    ];

    public function __construct(private SessionStoreInterface $session, private string $systemKey)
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
        $ctxToken = Security::encryptToken(
            (string) json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $this->systemKey,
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

    public function callbackContext(): ?array
    {
        $rawCookie = $this->session->getCookie('clogin_ctx');
        if ($rawCookie === null || $rawCookie === '') {
            return null;
        }
        $ctxRaw = Security::decryptToken($rawCookie, $this->systemKey);
        if ($ctxRaw === '') {
            return null;
        }
        $decoded = json_decode($ctxRaw, true);
        return is_array($decoded) ? $decoded : null;
    }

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

    public function resolveContextValue(?array $ctx, string $ctxKey, string $sessionKey): ?string
    {
        if (is_array($ctx) && isset($ctx[$ctxKey]) && is_string($ctx[$ctxKey])) {
            return $ctx[$ctxKey];
        }
        $sessionVal = $this->session->get($sessionKey);
        return is_string($sessionVal) ? $sessionVal : null;
    }
}
