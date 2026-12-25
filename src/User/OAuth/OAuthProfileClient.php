<?php

declare(strict_types=1);

/* OAuth 平台接口客户端封装：发起登录请求并把第三方返回资料归一化为内部结构。 */

namespace RainbowDrive\User\OAuth;

use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Security\OauthClient;

final class OAuthProfileClient
{
    private const API_URL_KEY = 'login_apiurl';
    private const APP_ID_KEY = 'login_appid';
    private const APP_KEY_KEY = 'login_appkey';

    public function __construct(
        private array $conf,
        private string $siteUrl,
        private SessionStoreInterface $session
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->apiUrl() !== '' && $this->appId() !== '' && $this->appKey() !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public function login(string $type, string $callback, string $state): array
    {
        return $this->client()->login($type, $callback, $state);
    }

    /**
     * @return array{openid?: string, nickname?: string, faceimg?: string, error?: string}
     */
    public function fetchProfile(string $code, string $typename): array
    {
        return $this->normalizeProfile($this->client()->callback($code), $typename);
    }

    /**
     * @param array<string, mixed> $arr
     * @return array{openid?: string, nickname?: string, faceimg?: string, error?: string}
     */
    public function normalizeProfile(array $arr, string $typename): array
    {
        if (isset($arr['code']) && intval($arr['code']) === 0) {
            $openid = $arr['social_uid'] ?? null;
            if (!is_string($openid) || $openid === '') {
                return ['error' => '获取' . $typename . '账号标识失败'];
            }
            $nickname = trim((string) ($arr['nickname'] ?? ''));
            if ($nickname === '' || $nickname === '-') {
                $nickname = $typename . '用户';
            }
            return [
                'openid' => $openid,
                'nickname' => $nickname,
                'faceimg' => (string) ($arr['faceimg'] ?? ''),
            ];
        }
        if (isset($arr['code'])) {
            $errcode = htmlspecialchars((string) ($arr['errcode'] ?? ''), ENT_QUOTES, 'UTF-8');
            $msg = htmlspecialchars((string) ($arr['msg'] ?? ''), ENT_QUOTES, 'UTF-8');
            return ['error' => '<h3>error:</h3>' . $errcode . '<h3>msg  :</h3>' . $msg];
        }
        return ['error' => '获取登录数据失败'];
    }

    private function client(): OauthClient
    {
        return new OauthClient(
            $this->apiUrl(),
            $this->appId(),
            $this->appKey(),
            $this->siteUrl,
            $this->session
        );
    }

    private function apiUrl(): string
    {
        return (string) ($this->conf[self::API_URL_KEY] ?? '');
    }

    private function appId(): string
    {
        return (string) ($this->conf[self::APP_ID_KEY] ?? '');
    }

    private function appKey(): string
    {
        return (string) ($this->conf[self::APP_KEY_KEY] ?? '');
    }
}
