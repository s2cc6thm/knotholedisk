<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use RuntimeException;
use Throwable;
use KnotholeDisk\Admin\Input\AdminPaymentConfigInput;
use KnotholeDisk\Billing\ShopHelper;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\User\Upload\UploadedFile;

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
        $uploadedFiles = [];
        try {
            $methods = [
                'qqpay' => [$input->qqpayQr, $input->clearQqpay],
                'wxpay' => [$input->wxpayQr, $input->clearWxpay],
                'alipay' => [$input->alipayQr, $input->clearAlipay],
            ];
            $pending = [];
            foreach ($methods as $method => [$file, $clear]) {
                if ($file !== null && $file->isPresent()) {
                    $pending[$method] = [$file, $this->validateQr($file)];
                }
            }
            $savedQr = [];
            foreach ($pending as $method => [$file, $ext]) {
                $savedQr[$method] = $this->storeQr($file, 'delay_' . $method . '_qr', $ext, $uploadedFiles);
            }
            $writes = [
                ['epay_enabled', $input->epayEnabled ? '1' : '0'],
                ['delay_enabled', $input->delayEnabled ? '1' : '0'],
                ['epay_api', trim($input->epayApi)],
                ['epay_pid', trim($input->epayPid)],
                ['epay_key', trim($input->epayKey)],
                ['delay_admin_email', trim($input->delayAdminEmail)],
            ];
            foreach ($methods as $method => [$file, $clear]) {
                if (isset($savedQr[$method])) {
                    $writes[] = ['delay_' . $method . '_qr', $savedQr[$method]];
                }
                if ($clear) {
                    $writes[] = ['delay_' . $method . '_qr', ''];
                }
            }
            $this->db->transaction(function () use ($writes): void {
                foreach ($writes as [$key, $value]) {
                    if (!$this->shop->saveSetting($key, $value)) {
                        throw new RuntimeException('支付配置保存失败');
                    }
                }
            });
            return ['ok' => true, 'msg' => '支付配置已保存。'];
        } catch (BusinessException $e) {
            $this->cleanupUploadedQr($uploadedFiles);
            $this->shop = new ShopHelper($this->db, $this->conf);
            return ['ok' => false, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->cleanupUploadedQr($uploadedFiles);
            $this->shop = new ShopHelper($this->db, $this->conf);
            Logger::error('Payment settings save failed: ' . $e->getMessage());
            return ['ok' => false, 'msg' => '支付配置保存失败，请稍后重试'];
        }
    }

    private function validateQr(UploadedFile $file): string
    {
        if ($file->error !== UPLOAD_ERR_OK || $file->size > 2 * 1024 * 1024) {
            throw new BusinessException('收款二维码上传失败或文件超过 2MB');
        }
        $ext = $file->extension();
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            throw new BusinessException('二维码仅支持 PNG、JPG、WEBP 图片');
        }
        return $ext;
    }

    private function storeQr(UploadedFile $file, string $field, string $ext, array &$uploadedFiles): string
    {
        $dir = ROOT . 'file/shop_qr/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new BusinessException('无法创建二维码目录');
        }
        $name = $field . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $target = $dir . $name;
        if (!move_uploaded_file($file->tmpName, $target)) {
            throw new BusinessException('二维码保存失败');
        }
        $uploadedFiles[] = $target;
        return 'file/shop_qr/' . $name;
    }

    private function cleanupUploadedQr(array $uploadedFiles): void
    {
        foreach ($uploadedFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}
