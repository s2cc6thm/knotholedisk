<?php

declare(strict_types=1);

namespace KnotholeDisk\Mail;

final class SmtpClient
{
    private string $error = '';
    private mixed $socket = null;

    public function __construct(private EmailConfig $config)
    {
    }

    public function send(string $to, string $message): bool
    {
        $errno = 0;
        $errstr = '';
        $host = $this->config->smtpSecure === 'ssl' ? 'ssl://' . $this->config->smtpServer : $this->config->smtpServer;
        $socket = @fsockopen($host, $this->config->smtpPort, $errno, $errstr, 30);

        if (!is_resource($socket)) {
            $this->error = "无法连接到SMTP服务器: {$errstr} ({$errno})";
            return false;
        }

        $this->socket = $socket;

        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '220') {
            $this->error = 'SMTP服务器连接失败: ' . $response;
            $this->close();
            return false;
        }

        $hostname = gethostname() ?: 'localhost';
        $this->sendCommand('EHLO ' . $hostname);
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '250') {
            $this->sendCommand('HELO ' . $hostname);
            $response = $this->getResponse();
            if (substr($response, 0, 3) !== '250') {
                $this->error = 'EHLO/HELO失败: ' . $response;
                $this->close();
                return false;
            }
        }

        if ($this->config->smtpSecure === 'tls' && $this->config->smtpPort === 587) {
            $this->sendCommand('STARTTLS');
            $response = $this->getResponse();
            if (substr($response, 0, 3) !== '220') {
                $this->error = 'STARTTLS失败: ' . $response;
                $this->close();
                return false;
            }

            if (stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                $this->error = 'TLS加密启用失败';
                $this->close();
                return false;
            }

            $this->sendCommand('EHLO ' . $hostname);
            $response = $this->getResponse();
            if (substr($response, 0, 3) !== '250') {
                $this->error = 'EHLO (after TLS)失败: ' . $response;
                $this->close();
                return false;
            }
        }

        $this->sendCommand('AUTH LOGIN');
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '334') {
            $this->error = 'AUTH LOGIN失败: ' . $response;
            $this->close();
            return false;
        }

        $this->sendCommand(base64_encode($this->config->smtpUser));
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '334') {
            $this->error = '用户名验证失败: ' . $response;
            $this->close();
            return false;
        }

        $this->sendCommand(base64_encode($this->config->smtpPass));
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '235') {
            $this->error = '密码验证失败: ' . $response;
            $this->close();
            return false;
        }

        $this->sendCommand('MAIL FROM:<' . $this->config->fromEmail . '>');
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '250') {
            $this->error = 'MAIL FROM失败: ' . $response;
            $this->close();
            return false;
        }

        $this->sendCommand('RCPT TO:<' . $to . '>');
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '250' && substr($response, 0, 3) !== '251') {
            $this->error = 'RCPT TO失败: ' . $response;
            $this->close();
            return false;
        }

        $this->sendCommand('DATA');
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '354') {
            $this->error = 'DATA命令失败: ' . $response;
            $this->close();
            return false;
        }

        $this->sendCommand($message . "\r\n.");
        $response = $this->getResponse();
        if (substr($response, 0, 3) !== '250') {
            $this->error = '邮件发送失败: ' . $response;
            $this->close();
            return false;
        }

        $this->sendCommand('QUIT');
        $this->close();

        return true;
    }

    public function error(): string
    {
        return $this->error;
    }

    private function sendCommand(string $command): void
    {
        if (is_resource($this->socket)) {
            fwrite($this->socket, $command . "\r\n");
        }
    }

    private function getResponse(): string
    {
        $response = '';
        if (is_resource($this->socket)) {
            while (($line = fgets($this->socket, 515)) !== false) {
                $response .= $line;
                if (substr($line, 3, 1) === ' ') {
                    break;
                }
            }
        }
        return $response;
    }

    private function close(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
            $this->socket = null;
        }
    }
}
