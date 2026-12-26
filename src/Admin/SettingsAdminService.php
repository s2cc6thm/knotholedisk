<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use InvalidArgumentException;
use KnotholeDisk\Admin\Input\AdminAccountSaveInput;
use KnotholeDisk\Admin\Input\AdminSettingsInput;
use KnotholeDisk\Api\Manifest\ApiManifest;
use KnotholeDisk\Billing\ShopFormatter;
use KnotholeDisk\Core\App;
use KnotholeDisk\Core\Settings;
use Closure;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Support\Security;

final class SettingsAdminService
{
    private static array $registeredAllowedKeys = [];
    private const ALLOWED_KEYS = [
        'title', 'site_icon', 'admin_qq', 'keywords', 'description', 'blackip', 'gonggao', 'tour_notice', 'gg_file', 'tongji',
        'filesearch', 'userlogin', 'quicklogin', 'login_apiurl', 'login_appid', 'login_appkey', 'login_qq', 'login_wx', 'forcelogin', 'verify_provider',
        'turnstile_sitekey', 'turnstile_secretkey', 'geetest_captcha_id', 'geetest_captcha_key', 'dingxiang_app_id', 'dingxiang_app_secret', 'dingxiang_api_server', 'message_rate_limit', 'user_storage_quota', 'user_traffic_quota',
        'traffic_quota_reset_interval', 'traffic_log_enabled', 'traffic_alert_enabled', 'traffic_alert_threshold', 'traffic_anomaly_detection', 'traffic_anomaly_window', 'traffic_anomaly_count', 'traffic_anomaly_avg_size', 'guest_ban_duration', 'user_anomaly_ban_enabled',
        'user_anomaly_ban_duration', 'green_check', 'apiurl', 'aliyun_ak', 'aliyun_sk', 'green_check_region', 'green_check_porn', 'green_label_porn', 'green_check_terrorism', 'green_label_terrorism',
        'qcloud_green_id', 'qcloud_green_key', 'api_open', 'api_referer', 'ip_type', 'trusted_proxy_ips', 'storage', 'uploadfile_type', 'downfile_type', 'downfile_protocol',
        'downfile_domain', 'filepath', 'upload_limit', 'upload_size', 'type_image', 'type_video', 'type_audio', 'type_block', 'name_block',
        'videoreview', 'oss_ak', 'oss_sk', 'oss_endpoint', 'oss_bucket', 'qcloud_id', 'qcloud_key', 'qcloud_region', 'qcloud_bucket', 'obs_ak',
        'obs_sk', 'obs_endpoint', 'obs_bucket', 'upyun_name', 'upyun_user', 'upyun_pwd', 'qiniu_ak', 'qiniu_sk', 'qiniu_bucket', 'qiniu_domain',
        'rainyun_ak', 'rainyun_sk', 'rainyun_bucket', 'rainyun_endpoint',
    ];
    private const PROTECTED_KEYS = ['admin_user','admin_pwd','syskey','version','recycle_cron_token'];

    public static function registerAllowedKeys(array $keys): void
    {
        foreach ($keys as $key) {
            if (!is_string($key) || $key === '' || in_array($key, self::PROTECTED_KEYS, true)) {
                throw new InvalidArgumentException('配置键无效');
            }
            self::$registeredAllowedKeys[$key] = true;
        }
    }

    public function __construct(private ConnectionInterface $db, private string $siteUrl = '', private ?Closure $settingChanged = null)
    {
    }

    public function modTitles(): array
    {
        return [
            'site' => '网站信息设置',
            'user' => '用户登录设置',
            'security' => '安全验证设置',
            'traffic' => '流量与配额设置',
            'file' => '文件上传设置',
            'green' => '图片检测设置',
            'api' => '系统 API 设置',
            'iptype' => 'IP地址设置',
            'account' => '账号管理设置',
            'announcement' => '用户中心公告管理',
            'tour' => '游客中心公告设置',
        ];
    }

    public function normalizeMod(string $mod): string
    {
        return array_key_exists($mod, $this->modTitles()) ? $mod : 'site';
    }

    public function titleFor(string $mod): string
    {
        $titles = $this->modTitles();
        return $titles[$mod] ?? $titles['site'];
    }

    public function pageData(string $mod, array $conf): array
    {
        if ($mod === 'security') {
            $rateRaw = isset($conf['message_rate_limit']) && $conf['message_rate_limit'] !== ''
                ? intval($conf['message_rate_limit'])
                : 3;
            return [
                'verifyProviderValue' => Security::humanVerifyProvider($conf),
                'messageRateLimitValue' => $rateRaw,
            ];
        }
        if ($mod === 'green') {
            return [
                'greenLabelPorn' => explode(',', (string) ($conf['green_label_porn'] ?? '')),
                'greenLabelTerrorism' => explode(',', (string) ($conf['green_label_terrorism'] ?? '')),
            ];
        }
        if ($mod === 'api') {
            $manifest = ApiManifest::all();
            $modules = [];
            foreach (($manifest['modules'] ?? []) as $code => $meta) {
                $key = 'api_module_' . $code;
                $enabled = !array_key_exists($key, $conf) || trim((string) $conf[$key]) === '' || (string) $conf[$key] === '1';
                $modules[] = [
                    'code' => (string) $code,
                    'title' => (string) ($meta['title'] ?? ''),
                    'desc' => (string) ($meta['desc'] ?? ''),
                    'enabled' => $enabled,
                ];
            }
            return [
                'apiModules' => $modules,
                'apiRootUrl' => ShopFormatter::baseUrl($this->siteUrl),
            ];
        }
        return [];
    }

    public function saveAll(AdminSettingsInput $input): void
    {
        $values = $input->values;
        foreach (array_keys($values) as $key) {
            if (in_array((string) $key, self::PROTECTED_KEYS, true)) {
                throw new InvalidArgumentException('系统保护配置不可通过设置表单修改');
            }
            $dynamicApiModule = str_starts_with((string) $key, 'api_module_')
                && array_key_exists(substr((string) $key, strlen('api_module_')), ApiManifest::all()['modules'] ?? []);
            if (!in_array((string) $key, self::ALLOWED_KEYS, true) && !isset(self::$registeredAllowedKeys[$key]) && !$dynamicApiModule) {
                throw new InvalidArgumentException('未知配置键：' . (string) $key);
            }
        }
        if ($input->greenLabelPorn !== null) {
            $values['green_label_porn'] = $input->greenLabelPorn;
        }
        if ($input->greenLabelTerrorism !== null) {
            $values['green_label_terrorism'] = $input->greenLabelTerrorism;
        }
        if ($input->siteIcon !== null) {
            $siteIcon = trim($input->siteIcon);
            if ($siteIcon !== '' && !preg_match('/^fa-[a-z0-9-]{1,40}$/', $siteIcon)) {
                throw new InvalidArgumentException('图标名称格式无效');
            }
            $values['site_icon'] = $siteIcon;
        }
        if ($input->adminQq !== null) {
            $adminQq = trim($input->adminQq);
            if ($adminQq !== '' && !preg_match('/^\d{5,12}$/', $adminQq)) {
                throw new InvalidArgumentException('管理员 QQ 格式无效');
            }
            $values['admin_qq'] = $adminQq;
        }
        if ($input->verifyProvider !== null) {
            if (!in_array($input->verifyProvider, ['off', 'dingxiang', 'geetest', 'turnstile'], true)) {
                throw new InvalidArgumentException('人机验证平台无效');
            }
        }
        $keyFieldValues = [
            'turnstile_sitekey' => [$input->turnstileSitekey, 'Turnstile Site Key'],
            'turnstile_secretkey' => [$input->turnstileSecretkey, 'Turnstile Secret Key'],
            'geetest_captcha_id' => [$input->geetestCaptchaId, '极验 Captcha ID'],
            'geetest_captcha_key' => [$input->geetestCaptchaKey, '极验 Captcha Key'],
            'dingxiang_app_id' => [$input->dingxiangAppId, '顶象 App ID'],
            'dingxiang_app_secret' => [$input->dingxiangAppSecret, '顶象 App Secret'],
        ];
        foreach ($keyFieldValues as $field => [$fieldValue, $label]) {
            if ($fieldValue === null) {
                continue;
            }
            $value = trim($fieldValue);
            if ($value !== '' && !preg_match('/^[A-Za-z0-9._-]{1,200}$/', $value)) {
                throw new InvalidArgumentException($label . ' 格式无效');
            }
            $values[$field] = $value;
        }
        if ($input->dingxiangApiServer !== null) {
            $server = trim($input->dingxiangApiServer);
            if ($server !== '') {
                if (!filter_var($server, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $server)) {
                    throw new InvalidArgumentException('顶象 API Server 格式无效');
                }
                $server = rtrim($server, '/');
            }
            $values['dingxiang_api_server'] = $server;
        }
        if ($input->verifyProvider !== null && $input->verifyProvider !== 'off') {
            $requirements = [
                'turnstile' => [['turnstile_sitekey', 'Site Key'], ['turnstile_secretkey', 'Secret Key']],
                'geetest' => [['geetest_captcha_id', 'Captcha ID'], ['geetest_captcha_key', 'Captcha Key']],
                'dingxiang' => [['dingxiang_app_id', 'App ID'], ['dingxiang_app_secret', 'App Secret']],
            ];
            foreach ($requirements[$input->verifyProvider] as $requirement) {
                $value = $values[$requirement[0]] ?? '';
                if (trim(is_scalar($value) ? (string) $value : '') === '') {
                    throw new InvalidArgumentException('启用该验证平台前请填写 ' . $requirement[1]);
                }
            }
        }
        if ($input->messageRateLimit !== null) {
            $limit = trim($input->messageRateLimit);
            if (!preg_match('/^\d{1,4}$/', $limit) || intval($limit) > 1000) {
                throw new InvalidArgumentException('消息发送频率限制无效');
            }
            $values['message_rate_limit'] = (string) intval($limit);
        }
        if ($input->ipType !== null) {
            $ipType = filter_var($input->ipType, FILTER_VALIDATE_INT);
            if ($ipType === false || !in_array($ipType, [0, 1, 2], true)) {
                throw new InvalidArgumentException('访客 IP 来源无效');
            }
            $values['ip_type'] = (string) $ipType;
        }
        if ($input->trustedProxyIps !== null) {
            $raw = trim($input->trustedProxyIps);
            $trusted = [];
            $parts = $raw === '' ? [] : (preg_split('/[\s,;|]+/', $raw) ?: []);
            foreach ($parts as $proxyIp) {
                $proxyIp = trim($proxyIp);
                if (!filter_var($proxyIp, FILTER_VALIDATE_IP)) {
                    throw new InvalidArgumentException('可信代理地址无效，请填写 IP 地址并用逗号或换行分隔');
                }
                $trusted[$proxyIp] = true;
            }
            $values['trusted_proxy_ips'] = implode(',', array_keys($trusted));
        }
        $settings = new Settings($this->db, $this->settingChanged);
        foreach ($values as $key => $value) {
            $settings->set((string) $key, $value);
        }
    }

    public function saveAccount(AdminAccountSaveInput $input, array $conf): array
    {
        $user = trim($input->user);
        $oldPwd = $input->oldPwd;
        $newPwd = $input->newPwd;
        $newPwd2 = $input->newPwd2;
        if ($user === '') {
            return ['ok' => false, 'msg' => '用户名不能为空！'];
        }
        $stored = (string) ($conf['admin_pwd'] ?? '');
        $valid = Security::isPasswordHash($stored)
            ? Security::verifyPasswordBcrypt($oldPwd, $stored)
            : hash_equals($stored, $oldPwd);
        if (!$valid) {
            return ['ok' => false, 'msg' => '旧密码不正确！'];
        }
        $hasNewPassword = $newPwd !== '' || $newPwd2 !== '';
        if ($hasNewPassword && $newPwd !== $newPwd2) {
            return ['ok' => false, 'msg' => '两次输入的密码不一致！'];
        }
        if ($hasNewPassword && mb_strlen($newPwd, 'UTF-8') < 6) {
            return ['ok' => false, 'msg' => '新密码长度不能少于6位！'];
        }
        $settings = new Settings($this->db, $this->settingChanged);
        $settings->set('admin_user', $user);
        if ($hasNewPassword) {
            $settings->set('admin_pwd', Security::hashPasswordBcrypt($newPwd));
        }
        return ['ok' => true, 'msg' => '修改成功！请重新登录'];
    }
}
