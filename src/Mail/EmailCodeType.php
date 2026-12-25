<?php

declare(strict_types=1);

namespace RainbowDrive\Mail;

enum EmailCodeType: string
{
    case REGISTER = 'register';
    case RESETPWD = 'resetpwd';
    case BIND = 'bind';
    case UNBIND = 'unbind';

    public function templateLabel(): string
    {
        return match ($this) {
            self::REGISTER => '注册账号',
            self::RESETPWD => '找回密码',
            self::BIND => '绑定邮箱',
            self::UNBIND => '解绑邮箱',
        };
    }

    public function subjectLabel(): string
    {
        return match ($this) {
            self::REGISTER => '注册验证',
            self::RESETPWD => '密码重置',
            self::BIND => '邮箱绑定',
            self::UNBIND => '邮箱解绑',
        };
    }
}
