<?php

declare(strict_types=1);

namespace RainbowDrive\Mail;

final class MailMessageBuilder
{
    public static function build(EmailConfig $config, string $to, string $subject, string $body, string $altBody): string
    {
        $boundary = bin2hex(random_bytes(16));

        $message = "MIME-Version: 1.0\r\n";
        $message .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
        $message .= 'From: =?UTF-8?B?' . base64_encode($config->fromName) . "?= <{$config->fromEmail}>\r\n";
        $message .= "To: {$to}\r\n";
        $message .= 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n";
        $message .= 'Date: ' . date('r') . "\r\n";
        $message .= "\r\n";

        if ($altBody !== '') {
            $message .= "--{$boundary}\r\n";
            $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: base64\r\n";
            $message .= "\r\n";
            $message .= chunk_split(base64_encode($altBody)) . "\r\n";
        }

        $message .= "--{$boundary}\r\n";
        $message .= "Content-Type: text/html; charset=UTF-8\r\n";
        $message .= "Content-Transfer-Encoding: base64\r\n";
        $message .= "\r\n";
        $message .= chunk_split(base64_encode($body)) . "\r\n";
        $message .= "--{$boundary}--\r\n";

        return $message;
    }
}
