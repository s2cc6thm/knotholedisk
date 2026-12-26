<?php

declare(strict_types=1);

namespace KnotholeDisk\Mail;

use KnotholeDisk\Database\ConnectionInterface;

final class EmailSender
{
    private string $error = '';
    private SmtpClient $smtpClient;

    public function __construct(private EmailConfig $config)
    {
        $this->smtpClient = new SmtpClient($config);
    }

    public static function fromDatabase(ConnectionInterface $db): self
    {
        return new self(EmailConfig::fromDatabase($db));
    }

    public function isReady(): bool
    {
        if (!$this->config->isEnabled) {
            $this->error = '邮件功能未启用';
            return false;
        }
        if ($this->config->smtpUser === '' || $this->config->smtpPass === '') {
            $this->error = '邮件服务器未配置';
            return false;
        }
        return true;
    }

    public function send(string $to, string $subject, string $body, string $altBody = ''): bool
    {
        if (!$this->isReady()) {
            return false;
        }

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error = '收件人邮箱格式不正确';
            return false;
        }

        $message = MailMessageBuilder::build($this->config, $to, $subject, $body, $altBody);

        if (function_exists('mail') && ini_get('sendmail_path')) {
            return $this->sendViaMail($to, $subject, $body);
        }

        $sent = $this->smtpClient->send($to, $message);
        if (!$sent) {
            $this->error = $this->smtpClient->error();
        }
        return $sent;
    }

    private function sendViaMail(string $to, string $subject, string $body): bool
    {
        $headers = "From: {$this->config->fromName} <{$this->config->fromEmail}>\r\n";
        $headers .= "Reply-To: {$this->config->fromEmail}\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

        $result = mail($to, $subject, $body, $headers);
        if (!$result) {
            $this->error = 'mail()函数发送失败';
        }
        return $result;
    }

    public function getError(): string
    {
        return $this->error;
    }

    public function getVerifyCodeTemplate(string $code, string $type): array
    {
        return VerifyCodeTemplate::render($this->config, $code, $type);
    }

    public function sendVerifyCode(string $to, string $code, string $type): bool
    {
        $template = $this->getVerifyCodeTemplate($code, $type);
        $subject = VerifyCodeTemplate::subject($this->config, $type);
        return $this->send($to, $subject, $template['html'], $template['text']);
    }
}
