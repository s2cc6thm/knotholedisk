<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Mail\EmailSender;

final class SystemInfoService
{

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private array $manifest
    ) {
    }

    public function systemInfo(): array
    {
        $modules = [];
        $manifestModules = $this->manifest['modules'] ?? [];
        if (is_array($manifestModules)) {
            foreach ($manifestModules as $code => $meta) {
                $modules[(string) $code] = ApiHelper::isModuleEnabled($this->conf, (string) $code);
            }
        }
        $emailSender = EmailSender::fromDatabase($this->db);
        $pay = new CloudApiPaymentHelper($this->db, $this->conf);
        return [
            'api_version' => $this->manifest['version'] ?? '',
            'modules' => $modules,
            'registration_open' => !empty($this->conf['userlogin']) && (string) $this->conf['userlogin'] === '1',
            'email_verification_required' => $emailSender->isReady(),
            'upload' => ['limit_mb' => intval($this->conf['upload_size'] ?? 0), 'chunk_size' => 8 * 1024 * 1024],
            'payment_methods' => $pay->paymentMethods(),
        ];
    }
}
