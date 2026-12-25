<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Admin\Input\AdminEmailConfigInput;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Mail\EmailVerify;

final class EmailAdminService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function ensureConfig(): EmailConfigRecord
    {
        $config = $this->db->getRow('SELECT * FROM pre_email_config WHERE id=1 LIMIT 1');
        if (!is_array($config)) {
            $this->db->exec(
                "INSERT INTO pre_email_config (id, smtp_server, smtp_port, smtp_user, smtp_pass, smtp_secure, from_email, from_name, is_enabled, updated_at) VALUES (1, 'smtp.qq.com', 587, '', '', 'tls', '', '树洞网盘', 0, NOW())"
            );
            $config = $this->db->getRow('SELECT * FROM pre_email_config WHERE id=1 LIMIT 1');
        }
        if (!is_array($config)) {
            return new EmailConfigRecord(1, 'smtp.qq.com', 587, '', '', 'tls', '', '树洞网盘', 0, '');
        }
        return EmailConfigRecord::fromRow($config);
    }

    public function stats(): array
    {
        return [
            'total' => $this->db->getColumn('SELECT COUNT(*) FROM pre_email_verify'),
            'used' => $this->db->getColumn('SELECT COUNT(*) FROM pre_email_verify WHERE is_used=1'),
            'unused' => $this->db->getColumn('SELECT COUNT(*) FROM pre_email_verify WHERE is_used=0'),
            'expired' => $this->db->getColumn('SELECT COUNT(*) FROM pre_email_verify WHERE expire_at < NOW() AND is_used=0'),
        ];
    }

    public function saveConfig(AdminEmailConfigInput $input): array
    {
        $server = trim($input->smtpServer);
        $port = $input->smtpPort;
        $user = trim($input->smtpUser);
        $pass = trim($input->smtpPass);
        $secure = trim($input->smtpSecure);
        $fromEmail = trim($input->fromEmail);
        $fromName = trim($input->fromName);
        $enabled = $input->enabled ? 1 : 0;
        if ($server === '' || $user === '' || $pass === '' || $fromEmail === '') {
            return ['code' => -1, 'msg' => '请填写完整配置信息'];
        }
        if ($port <= 0 || $port > 65535) {
            return ['code' => -1, 'msg' => 'SMTP端口不正确'];
        }
        $result = $this->db->exec(
            'UPDATE pre_email_config SET smtp_server=:smtp_server, smtp_port=:smtp_port, smtp_user=:smtp_user, smtp_pass=:smtp_pass, smtp_secure=:smtp_secure, from_email=:from_email, from_name=:from_name, is_enabled=:is_enabled, updated_at=NOW() WHERE id=1',
            [
                ':smtp_server' => $server,
                ':smtp_port' => $port,
                ':smtp_user' => $user,
                ':smtp_pass' => $pass,
                ':smtp_secure' => $secure,
                ':from_email' => $fromEmail,
                ':from_name' => $fromName,
                ':is_enabled' => $enabled,
            ]
        );
        if ($result !== false) {
            return ['code' => 0, 'msg' => '配置保存成功'];
        }
        return ['code' => -1, 'msg' => '配置保存失败'];
    }

    public function testEmail(string $email): array
    {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '请输入正确的测试邮箱地址'];
        }
        return EmailVerify::fromDatabase($this->db)->sendCode($email, 'bind');
    }

    public function cleanup(int $days): int
    {
        if ($days < 1) {
            $days = 7;
        }
        return EmailVerify::fromDatabase($this->db)->cleanupExpiredCodes($days);
    }
}
