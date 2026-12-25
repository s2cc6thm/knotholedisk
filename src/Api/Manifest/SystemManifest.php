<?php

declare(strict_types=1);

namespace RainbowDrive\Api\Manifest;

final class SystemManifest
{
    public static function actions(): array
    {
        return [
            'system_info' => [
                'module' => 'account', 'public' => false, 'method' => 'GET',
                'title' => '获取系统能力信息',
                'desc' => '返回当前开放的接口模块、注册与邮件验证设置、上传限制和可用支付方式，供客户端动态适配。',
                'params' => [],
                'returns' => [
                    ['api_version', 'string', '接口版本'],
                    ['modules', 'object', '各模块是否开放，键为模块代码，值为布尔值'],
                    ['registration_open', 'bool', '是否开放注册'],
                    ['email_verification_required', 'bool', '注册是否强制邮箱验证'],
                    ['upload.limit_mb', 'int', '单文件上传大小限制，0 表示不限'],
                    ['upload.chunk_size', 'int', '分块上传分块大小（字节）'],
                    ['payment_methods', 'array', '可用支付方式列表'],
                ],
            ],
            'register_send_code' => [
                'module' => 'account', 'public' => true, 'method' => 'POST',
                'title' => '发送注册邮箱验证码',
                'desc' => '邮件服务启用时，注册前向邮箱发送验证码。同一邮箱有发送频率与每日次数限制。',
                'params' => [
                    ['email', 'string', '是', '接收验证码的邮箱'],
                ],
                'returns' => [
                    ['sent', 'bool', '是否发送成功'],
                    ['expires_in', 'int', '验证码有效期（秒）'],
                ],
            ],
            'register' => [
                'module' => 'account', 'public' => true, 'method' => 'POST',
                'title' => '用户注册',
                'desc' => '注册新账号并直接返回 30 天 Token。若系统启用邮件服务，必须提供该邮箱收到的验证码。',
                'params' => [
                    ['username', 'string', '是', '4-20 位字母、数字或下划线'],
                    ['password', 'string', '是', '6-64 位密码'],
                    ['nickname', 'string', '否', '昵称，不超过 20 字符，默认同用户名'],
                    ['email', 'string', '否', '邮箱，启用邮件服务时必填'],
                    ['email_code', 'string', '否', '邮箱验证码，启用邮件服务时必填'],
                ],
                'returns' => [
                    ['uid', 'int', '用户 ID'],
                    ['username', 'string', '用户名'],
                    ['nickname', 'string', '昵称'],
                    ['token', 'string', '访问 Token'],
                    ['expires_at', 'int', 'Token 过期时间戳（30 天）'],
                    ['expires_in', 'int', 'Token 有效秒数'],
                ],
            ],
            'login' => [
                'module' => 'account', 'public' => true, 'method' => 'POST',
                'title' => '用户登录',
                'desc' => '使用用户名和密码登录，返回 30 天有效期的无状态 Token。',
                'params' => [
                    ['username', 'string', '是', '用户名'],
                    ['password', 'string', '是', '密码'],
                ],
                'returns' => [
                    ['token', 'string', '访问 Token'],
                    ['expires_at', 'int', 'Token 过期时间戳'],
                    ['expires_in', 'int', 'Token 有效秒数'],
                    ['user', 'object', '用户资料对象'],
                    ['user.uid', 'int', '用户 ID'],
                    ['user.username', 'string', '用户名'],
                    ['user.nickname', 'string', '昵称'],
                    ['user.email', 'string', '邮箱'],
                    ['user.level', 'int', '等级'],
                ],
            ],
            'account_profile' => [
                'module' => 'account', 'public' => false, 'method' => 'GET',
                'title' => '获取个人资料',
                'desc' => '获取当前登录用户的资料与账户状态。',
                'params' => [],
                'returns' => [
                    ['uid', 'int', '用户 ID'],
                    ['username', 'string', '用户名'],
                    ['nickname', 'string', '昵称'],
                    ['email', 'string', '邮箱'],
                    ['level', 'int', '等级'],
                    ['enable', 'int', '账号状态：1 正常，0 禁用'],
                    ['addtime', 'string', '注册时间'],
                    ['lasttime', 'string', '最近登录时间'],
                    ['loginip', 'string', '最近登录 IP'],
                ],
            ],
            'account_update' => [
                'module' => 'account', 'public' => false, 'method' => 'POST',
                'title' => '更新个人资料',
                'desc' => '修改昵称和邮箱。',
                'params' => [
                    ['nickname', 'string', '是', '昵称，不超过 20 字符'],
                    ['email', 'string', '否', '邮箱，留空表示清除'],
                ],
                'returns' => [
                    ['nickname', 'string', '更新后的昵称'],
                    ['email', 'string', '更新后的邮箱'],
                ],
            ],
            'account_change_password' => [
                'module' => 'account', 'public' => false, 'method' => 'POST',
                'title' => '修改密码',
                'desc' => '校验原密码后修改密码，修改成功后旧 Token 立即失效，需要重新登录。',
                'params' => [
                    ['old_password', 'string', '是', '原密码'],
                    ['new_password', 'string', '是', '新密码，6-64 位'],
                    ['confirm_password', 'string', '是', '确认新密码'],
                ],
                'returns' => [
                    ['changed', 'bool', '是否成功'],
                    ['relogin_required', 'bool', '是否需要重新登录'],
                ],
            ],
        ];
    }
}
