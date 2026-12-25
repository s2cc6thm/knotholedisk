<?php

declare(strict_types=1);

use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Settings;

if (!defined('IN_CRONLITE') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

switch ($act) {
    case 'set':
        if (!csrf_verify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }

        if (isset($_POST['green_label_porn']) && is_array($_POST['green_label_porn'])) {
            $_POST['green_label_porn'] = implode(',', $_POST['green_label_porn']);
        }
        if (isset($_POST['green_label_terrorism']) && is_array($_POST['green_label_terrorism'])) {
            $_POST['green_label_terrorism'] = implode(',', $_POST['green_label_terrorism']);
        }
        if (isset($_POST['site_icon'])) {
            $siteIcon = trim((string) $_POST['site_icon']);
            if ($siteIcon !== '' && !preg_match('/^fa-[a-z0-9-]{1,40}$/', $siteIcon)) {
                JsonResponse::error('图标名称格式无效');
            }
            $_POST['site_icon'] = $siteIcon;
        }
        if (isset($_POST['admin_qq'])) {
            $adminQq = trim((string) $_POST['admin_qq']);
            if ($adminQq !== '' && !preg_match('/^\d{5,12}$/', $adminQq)) {
                JsonResponse::error('管理员 QQ 格式无效');
            }
            $_POST['admin_qq'] = $adminQq;
        }
        if (isset($_POST['verify_provider'])) {
            $verifyProvider = (string) $_POST['verify_provider'];
            if (!in_array($verifyProvider, ['off', 'dingxiang', 'geetest', 'turnstile'], true)) {
                JsonResponse::error('人机验证平台无效');
            }
        }
        $keyFields = [
            'turnstile_sitekey' => 'Turnstile Site Key',
            'turnstile_secretkey' => 'Turnstile Secret Key',
            'geetest_captcha_id' => '极验 Captcha ID',
            'geetest_captcha_key' => '极验 Captcha Key',
            'dingxiang_app_id' => '顶象 App ID',
            'dingxiang_app_secret' => '顶象 App Secret',
        ];
        foreach ($keyFields as $field => $label) {
            if (!isset($_POST[$field])) {
                continue;
            }
            $value = trim((string) $_POST[$field]);
            if ($value !== '' && !preg_match('/^[A-Za-z0-9._-]{1,200}$/', $value)) {
                JsonResponse::error($label . ' 格式无效');
            }
            $_POST[$field] = $value;
        }
        if (isset($_POST['dingxiang_api_server'])) {
            $dingxiangApiServer = trim((string) $_POST['dingxiang_api_server']);
            if ($dingxiangApiServer !== '') {
                if (!filter_var($dingxiangApiServer, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $dingxiangApiServer)) {
                    JsonResponse::error('顶象 API Server 格式无效');
                }
                $dingxiangApiServer = rtrim($dingxiangApiServer, '/');
            }
            $_POST['dingxiang_api_server'] = $dingxiangApiServer;
        }
        if (isset($_POST['verify_provider']) && $_POST['verify_provider'] !== 'off') {
            $requirements = [
                'turnstile' => [['turnstile_sitekey', 'Site Key'], ['turnstile_secretkey', 'Secret Key']],
                'geetest' => [['geetest_captcha_id', 'Captcha ID'], ['geetest_captcha_key', 'Captcha Key']],
                'dingxiang' => [['dingxiang_app_id', 'App ID'], ['dingxiang_app_secret', 'App Secret']],
            ];
            $provider = (string) $_POST['verify_provider'];
            foreach ($requirements[$provider] as $requirement) {
                if (trim((string) ($_POST[$requirement[0]] ?? '')) === '') {
                    JsonResponse::error('启用该验证平台前请填写 ' . $requirement[1]);
                }
            }
        }
        if (isset($_POST['message_rate_limit'])) {
            $messageRateLimit = trim((string) $_POST['message_rate_limit']);
            if (!preg_match('/^\d{1,4}$/', $messageRateLimit) || intval($messageRateLimit) > 1000) {
                JsonResponse::error('消息发送频率限制无效');
            }
            $_POST['message_rate_limit'] = (string) intval($messageRateLimit);
        }
        if (isset($_POST['ip_type'])) {
            $ipType = filter_var($_POST['ip_type'], FILTER_VALIDATE_INT);
            if ($ipType === false || !in_array($ipType, [0, 1, 2], true)) {
                JsonResponse::error('访客 IP 来源无效');
            }
            $_POST['ip_type'] = (string) $ipType;
        }
        if (isset($_POST['trusted_proxy_ips'])) {
            $rawTrustedProxyIps = trim((string) $_POST['trusted_proxy_ips']);
            $trustedProxyIps = [];
            foreach ($rawTrustedProxyIps === '' ? [] : preg_split('/[\s,;|]+/', $rawTrustedProxyIps) as $proxyIp) {
                $proxyIp = trim($proxyIp);
                if (!filter_var($proxyIp, FILTER_VALIDATE_IP)) {
                    JsonResponse::error('可信代理地址无效，请填写 IP 地址并用逗号或换行分隔');
                }
                $trustedProxyIps[$proxyIp] = true;
            }
            $_POST['trusted_proxy_ips'] = implode(',', array_keys($trustedProxyIps));
        }

        unset($_POST['csrf_token']);
        foreach ($_POST as $k => $v) {
            Settings::saveSetting($k, $v, $DB);
        }
        JsonResponse::success([], 'succ');
        break;
}
