<?php

declare(strict_types=1);

/* 聚合 OAuth 快捷登录客户端，通过注入 SessionStoreInterface 与显式参数避免直接读写超全局变量。 */

namespace RainbowDrive\Security;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\SessionStoreInterface;

class OauthClient
{
    private const SESSION_STATE_KEY = 'Oauth_state';

    private string $apiUrl;
    private string $appId;
    private string $appKey;
    private string $callback;
    private SessionStoreInterface $session;

    public function __construct(
        string $apiUrl,
        string $appId,
        string $appKey,
        string $siteUrl,
        ?SessionStoreInterface $session = null
    ) {
        $base = rtrim($apiUrl, '/') . '/';
        $this->apiUrl = $base . 'connect.php';
        $this->appId = $appId;
        $this->appKey = $appKey;
        $this->callback = rtrim($siteUrl, '/') . '/login.php';
        $this->session = $session ?? App::session();
    }

    /**
     * @return array<string, mixed>
     */
    public function login(string $type, ?string $callback = null, ?string $state = null): array
    {
        if ($state === null) {
            $state = bin2hex(random_bytes(16));
        }
        $this->session->set(self::SESSION_STATE_KEY, $state);

        if ($callback === null) {
            $callback = $this->callback;
        }

        $query = http_build_query([
            'act' => 'login',
            'appid' => $this->appId,
            'appkey' => $this->appKey,
            'type' => $type,
            'redirect_uri' => $callback,
            'state' => $state,
        ]);

        return $this->requestJson(
            $this->apiUrl . '?' . $query,
            '快捷登录接口无响应',
            '快捷登录接口返回数据格式错误'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function callback(string $code = ''): array
    {
        $query = http_build_query([
            'act' => 'callback',
            'appid' => $this->appId,
            'appkey' => $this->appKey,
            'code' => $code,
        ]);

        return $this->requestJson(
            $this->apiUrl . '?' . $query,
            '快捷登录回调接口无响应',
            '快捷登录回调返回数据格式错误'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function query(string $type, string $socialUid): array
    {
        $query = http_build_query([
            'act' => 'query',
            'appid' => $this->appId,
            'appkey' => $this->appKey,
            'type' => $type,
            'social_uid' => $socialUid,
        ]);

        return $this->requestJson(
            $this->apiUrl . '?' . $query,
            '快捷登录查询接口无响应',
            '快捷登录查询返回数据格式错误'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function requestJson(string $url, string $emptyMsg, string $invalidMsg): array
    {
        $ch = curl_init();
        if ($ch === false) {
            return ['code' => ApiCode::ERROR->value, 'msg' => 'cURL 初始化失败'];
        }

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'Accept-Language: zh-CN,zh;q=0.9',
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError !== '') {
            return ['code' => ApiCode::ERROR->value, 'msg' => 'cURL 错误: ' . $curlError];
        }

        if ($httpCode !== 200) {
            return ['code' => ApiCode::ERROR->value, 'msg' => 'HTTP 错误: ' . $httpCode];
        }

        if (!is_string($response) || $response === '') {
            return ['code' => ApiCode::ERROR->value, 'msg' => $emptyMsg];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return ['code' => ApiCode::ERROR->value, 'msg' => $invalidMsg];
        }

        return $decoded;
    }
}
