<?php

declare(strict_types=1);

namespace RainbowDrive\Mail;

use Throwable;
use RainbowDrive\Database\ConnectionInterface;

final class EmailConfig
{
    public const DEFAULT_SMTP_SERVER = 'smtp.qq.com';
    public const DEFAULT_SMTP_PORT = 587;
    public const DEFAULT_SMTP_SECURE = 'tls';
    public const DEFAULT_FROM_NAME = '树洞网盘';

    public function __construct(
        public readonly string $smtpServer,
        public readonly int $smtpPort,
        public readonly string $smtpUser,
        public readonly string $smtpPass,
        public readonly string $smtpSecure,
        public readonly string $fromEmail,
        public readonly string $fromName,
        public readonly bool $isEnabled
    ) {
    }

    public static function fromArray(array $config): self
    {
        $smtpUser = (string) ($config['smtp_user'] ?? '');
        return new self(
            (string) ($config['smtp_server'] ?? self::DEFAULT_SMTP_SERVER),
            (int) ($config['smtp_port'] ?? self::DEFAULT_SMTP_PORT),
            $smtpUser,
            (string) ($config['smtp_pass'] ?? ''),
            (string) ($config['smtp_secure'] ?? self::DEFAULT_SMTP_SECURE),
            (string) ($config['from_email'] ?? $smtpUser),
            (string) ($config['from_name'] ?? self::DEFAULT_FROM_NAME),
            (int) ($config['is_enabled'] ?? 0) !== 0
        );
    }

    public static function fromDatabase(ConnectionInterface $db): self
    {
        try {
            $config = $db->getRow('SELECT * FROM pre_email_config WHERE id=1 LIMIT 1');
        } catch (Throwable) {
            $config = false;
        }
        return self::fromArray(is_array($config) ? $config : []);
    }
}
