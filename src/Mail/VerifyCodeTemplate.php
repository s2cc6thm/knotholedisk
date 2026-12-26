<?php

declare(strict_types=1);

namespace KnotholeDisk\Mail;

final class VerifyCodeTemplate
{
    public static function render(EmailConfig $config, string $code, string $type): array
    {
        $typeName = EmailCodeType::tryFrom($type)?->templateLabel() ?? '验证操作';
        $safeFromName = htmlspecialchars($config->fromName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>邮箱验证码</title>
    <style>
        body { font-family: 'Microsoft YaHei', Arial, sans-serif; background-color: #f5f5f5; margin: 0; padding: 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .header { background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%); padding: 30px; text-align: center; }
        .header h1 { color: #ffffff; margin: 0; font-size: 24px; }
        .content { padding: 40px 30px; }
        .greeting { font-size: 16px; color: #333; margin-bottom: 20px; }
        .info { font-size: 14px; color: #666; margin-bottom: 30px; line-height: 1.6; }
        .code-box { background: #f8f9fa; border: 2px dashed #14b8a6; border-radius: 8px; padding: 20px; text-align: center; margin: 30px 0; }
        .code { font-size: 32px; font-weight: bold; color: #0f766e; letter-spacing: 8px; }
        .code-label { font-size: 14px; color: #888; margin-bottom: 10px; }
        .warning { background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; margin-top: 30px; font-size: 13px; color: #856404; }
        .footer { background: #f8f9fa; padding: 20px; text-align: center; font-size: 12px; color: #888; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>{$safeFromName}</h1>
        </div>
        <div class="content">
            <div class="greeting">您好！</div>
            <div class="info">
                您正在进行<strong>{$typeName}</strong>操作，请输入以下验证码完成验证。
                <br><br>
                该验证码将于 <strong>10分钟</strong> 后过期，请尽快使用。
            </div>
            <div class="code-box">
                <div class="code-label">您的验证码</div>
                <div class="code">{$safeCode}</div>
            </div>
            <div class="warning">
                <strong>温馨提示：</strong><br>
                1. 验证码仅用于{$typeName}，请勿泄露给他人<br>
                2. 如非本人操作，请忽略此邮件<br>
                3. 验证码有效期为10分钟
            </div>
        </div>
        <div class="footer">
            此邮件由系统自动发送，请勿回复<br>
            &copy; {$safeFromName} 版权所有
        </div>
    </div>
</body>
</html>
HTML;

        $altBody = "您好！\n\n";
        $altBody .= "您正在进行{$typeName}操作，请输入以下验证码完成验证。\n\n";
        $altBody .= "验证码：{$code}\n\n";
        $altBody .= "该验证码将于10分钟后过期，请尽快使用。\n\n";
        $altBody .= "如非本人操作，请忽略此邮件。\n";
        $altBody .= '此邮件由系统自动发送，请勿回复。';

        return ['html' => $html, 'text' => $altBody];
    }

    public static function subject(EmailConfig $config, string $type): string
    {
        $label = EmailCodeType::tryFrom($type)?->subjectLabel() ?? '邮箱验证';
        return $label . ' - ' . $config->fromName;
    }
}
