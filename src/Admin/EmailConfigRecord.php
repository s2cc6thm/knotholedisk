<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

final class EmailConfigRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $smtpServer,
        public readonly int $smtpPort,
        public readonly string $smtpUser,
        public readonly string $smtpPass,
        public readonly string $smtpSecure,
        public readonly string $fromEmail,
        public readonly string $fromName,
        public readonly int $isEnabled,
        public readonly string $updatedAt
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            smtpServer: (string) ($row['smtp_server'] ?? ''),
            smtpPort: (int) ($row['smtp_port'] ?? 0),
            smtpUser: (string) ($row['smtp_user'] ?? ''),
            smtpPass: (string) ($row['smtp_pass'] ?? ''),
            smtpSecure: (string) ($row['smtp_secure'] ?? ''),
            fromEmail: (string) ($row['from_email'] ?? ''),
            fromName: (string) ($row['from_name'] ?? ''),
            isEnabled: (int) ($row['is_enabled'] ?? 0),
            updatedAt: (string) ($row['updated_at'] ?? '')
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'smtp_server' => $this->smtpServer,
            'smtp_port' => $this->smtpPort,
            'smtp_user' => $this->smtpUser,
            'smtp_pass' => $this->smtpPass,
            'smtp_secure' => $this->smtpSecure,
            'from_email' => $this->fromEmail,
            'from_name' => $this->fromName,
            'is_enabled' => $this->isEnabled,
            'updated_at' => $this->updatedAt,
        ];
    }
}
