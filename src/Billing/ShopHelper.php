<?php

declare(strict_types=1);

namespace RainbowDrive\Billing;

use Exception;
use RainbowDrive\Core\Settings;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Mail\EmailSender;

final class ShopHelper
{
    private Settings $settings;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->settings = new Settings($db);
    }

    public function setting(string $key, mixed $default = ''): mixed
    {
        $fullKey = 'shop_' . $key;
        return array_key_exists($fullKey, $this->conf) ? $this->conf[$fullKey] : $default;
    }

    public function saveSetting(string $key, mixed $value): bool
    {
        $saved = $this->settings->set('shop_' . $key, $value);
        if ($saved) {
            $this->conf['shop_' . $key] = $value;
        }
        return $saved;
    }

    public function sendEmail(string $to, string $subject, string $html): bool
    {
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            $sender = EmailSender::fromDatabase($this->db);
            return $sender->send($to, $subject, $html, strip_tags($html));
        } catch (Exception) {
            return false;
        }
    }
}
