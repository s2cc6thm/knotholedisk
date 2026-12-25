<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use Exception;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Database\ConnectionInterface;

final class PaymentAdminService
{
    private ShopHelper $shop;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->shop = new ShopHelper($db, $conf);
    }

    public function pageData(): array
    {
        $settings = [
            'epay_enabled' => $this->shop->setting('epay_enabled') === '1',
            'epay_api' => (string) $this->shop->setting('epay_api'),
            'epay_pid' => (string) $this->shop->setting('epay_pid'),
            'epay_key' => (string) $this->shop->setting('epay_key'),
            'delay_enabled' => $this->shop->setting('delay_enabled') === '1',
            'delay_admin_email' => (string) $this->shop->setting('delay_admin_email'),
        ];
        $methods = [];
        foreach (['qqpay' => 'QQ 支付', 'wxpay' => '微信支付', 'alipay' => '支付宝'] as $key => $label) {
            $methods[] = [
                'key' => $key,
                'label' => $label,
                'qr' => (string) $this->shop->setting('delay_' . $key . '_qr'),
            ];
        }
        return ['paySettings' => $settings, 'paymentMethods' => $methods];
    }

    public function handlePost(array $post, array $files): array
    {
        try {
            foreach (['epay_enabled', 'delay_enabled'] as $key) {
                $this->shop->saveSetting($key, isset($post[$key]) ? '1' : '0');
            }
            foreach (['epay_api', 'epay_pid', 'epay_key', 'delay_admin_email'] as $key) {
                $this->shop->saveSetting($key, trim((string) ($post[$key] ?? '')));
            }
            foreach (['qqpay', 'wxpay', 'alipay'] as $method) {
                $file = $this->uploadQr($files, 'delay_' . $method . '_qr');
                if ($file !== null) {
                    $this->shop->saveSetting('delay_' . $method . '_qr', $file);
                }
                if (isset($post['clear_' . $method])) {
                    $this->shop->saveSetting('delay_' . $method . '_qr', '');
                }
            }
            return ['ok' => true, 'msg' => '支付配置已保存。'];
        } catch (Exception $e) {
            return ['ok' => false, 'msg' => $e->getMessage()];
        }
    }

    private function uploadQr(array $files, string $field): ?string
    {
        $file = $files[$field] ?? null;
        if (!is_array($file) || empty($file['name']) || intval($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (intval($file['error'] ?? 0) !== UPLOAD_ERR_OK || intval($file['size'] ?? 0) > 2 * 1024 * 1024) {
            throw new Exception('收款二维码上传失败或文件超过 2MB');
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            throw new Exception('二维码仅支持 PNG、JPG、WEBP 图片');
        }
        $dir = ROOT . 'file/shop_qr/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new Exception('无法创建二维码目录');
        }
        $name = $field . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . $name)) {
            throw new Exception('二维码保存失败');
        }
        return 'file/shop_qr/' . $name;
    }
}
