<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use Throwable;
use RainbowDrive\Admin\Input\AdminPaymentConfigInput;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\User\Upload\UploadedFile;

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

    public function handlePost(AdminPaymentConfigInput $input): array
    {
        try {
            $this->shop->saveSetting('epay_enabled', $input->epayEnabled ? '1' : '0');
            $this->shop->saveSetting('delay_enabled', $input->delayEnabled ? '1' : '0');
            $this->shop->saveSetting('epay_api', trim($input->epayApi));
            $this->shop->saveSetting('epay_pid', trim($input->epayPid));
            $this->shop->saveSetting('epay_key', trim($input->epayKey));
            $this->shop->saveSetting('delay_admin_email', trim($input->delayAdminEmail));
            $methods = [
                'qqpay' => [$input->qqpayQr, $input->clearQqpay],
                'wxpay' => [$input->wxpayQr, $input->clearWxpay],
                'alipay' => [$input->alipayQr, $input->clearAlipay],
            ];
            foreach ($methods as $method => [$file, $clear]) {
                $saved = $this->uploadQr($file, 'delay_' . $method . '_qr');
                if ($saved !== null) {
                    $this->shop->saveSetting('delay_' . $method . '_qr', $saved);
                }
                if ($clear) {
                    $this->shop->saveSetting('delay_' . $method . '_qr', '');
                }
            }
            return ['ok' => true, 'msg' => '支付配置已保存。'];
        } catch (BusinessException $e) {
            return ['ok' => false, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            Logger::error('Payment settings save failed: ' . $e->getMessage());
            return ['ok' => false, 'msg' => '支付配置保存失败，请稍后重试'];
        }
    }

    private function uploadQr(?UploadedFile $file, string $field): ?string
    {
        if ($file === null || !$file->isPresent()) {
            return null;
        }
        if ($file->error !== UPLOAD_ERR_OK || $file->size > 2 * 1024 * 1024) {
            throw new BusinessException('收款二维码上传失败或文件超过 2MB');
        }
        $ext = $file->extension();
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            throw new BusinessException('二维码仅支持 PNG、JPG、WEBP 图片');
        }
        $dir = ROOT . 'file/shop_qr/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new BusinessException('无法创建二维码目录');
        }
        $name = $field . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($file->tmpName, $dir . $name)) {
            throw new BusinessException('二维码保存失败');
        }
        return 'file/shop_qr/' . $name;
    }
}
