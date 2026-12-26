<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Services;

use KnotholeDisk\Admin\AdminLoginService;
use KnotholeDisk\Admin\AnnouncementAdminService;
use KnotholeDisk\Admin\CardAdminService;
use KnotholeDisk\Admin\DashboardAdminService;
use KnotholeDisk\Admin\EmailAdminService;
use KnotholeDisk\Admin\IpBanAdminService;
use KnotholeDisk\Admin\MessageAdminService;
use KnotholeDisk\Admin\OperationsAdminService;
use KnotholeDisk\Admin\OrderAdminService;
use KnotholeDisk\Admin\PaymentAdminService;
use KnotholeDisk\Admin\RecycleCronService;
use KnotholeDisk\Admin\SettingsAdminService;
use KnotholeDisk\Admin\ShopAdminService;
use KnotholeDisk\Admin\TrafficAdminService;
use KnotholeDisk\Admin\TrafficResetDiagnosticService;
use KnotholeDisk\Admin\UpdateAdminService;
use KnotholeDisk\Admin\UserAdminService;
use KnotholeDisk\Admin\WithdrawalAdminService;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\Core\App;

final class AdminServices
{
    private ?DashboardAdminService $dashboardAdmin = null;
    private ?AdminLoginService $adminLogin = null;
    private ?SettingsAdminService $settingsAdmin = null;
    private ?AnnouncementAdminService $announcementAdmin = null;
    private ?TrafficAdminService $trafficAdmin = null;
    private ?EmailAdminService $emailAdmin = null;
    private ?IpBanAdminService $ipBanAdmin = null;
    private ?OperationsAdminService $operationsAdmin = null;
    private ?OrderAdminService $orderAdmin = null;
    private ?PaymentAdminService $paymentAdmin = null;
    private ?RecycleCronService $recycleCron = null;
    private ?ShopAdminService $shopAdmin = null;
    private ?UpdateAdminService $updateAdmin = null;
    private ?WithdrawalAdminService $withdrawalAdmin = null;
    private ?TrafficResetDiagnosticService $trafficResetDiagnostic = null;
    private ?UserAdminService $userAdmin = null;
    private ?CardAdminService $cardAdmin = null;
    private ?MessageAdminService $messageAdmin = null;

    public function __construct(private ApplicationContext $ctx)
    {
    }

    public function dashboardAdmin(): DashboardAdminService
    {
        return $this->dashboardAdmin ??= new DashboardAdminService(
            $this->ctx->db,
            date('Y-m-d H:i:s'),
            (string) $this->ctx->request->server('SERVER_SOFTWARE', '')
        );
    }

    public function adminLogin(): AdminLoginService
    {
        return $this->adminLogin ??= new AdminLoginService(
            $this->ctx->conf,
            $this->ctx->passwordHash
        );
    }

    public function settingsAdmin(): SettingsAdminService
    {
        return $this->settingsAdmin ??= new SettingsAdminService(
            $this->ctx->db,
            $this->ctx->siteUrl(),
            function (string $key, mixed $value): void {
                App::setSettingValue($key, $value);
                $this->ctx->setSetting($key, $value);
            }
        );
    }

    public function announcementAdmin(): AnnouncementAdminService
    {
        return $this->announcementAdmin ??= new AnnouncementAdminService($this->ctx->db);
    }

    public function trafficAdmin(): TrafficAdminService
    {
        return $this->trafficAdmin ??= new TrafficAdminService($this->ctx->db, $this->ctx->conf);
    }

    public function emailAdmin(): EmailAdminService
    {
        return $this->emailAdmin ??= new EmailAdminService($this->ctx->db);
    }

    public function ipBanAdmin(): IpBanAdminService
    {
        return $this->ipBanAdmin ??= new IpBanAdminService($this->ctx->db);
    }

    public function operationsAdmin(): OperationsAdminService
    {
        return $this->operationsAdmin ??= new OperationsAdminService($this->ctx->db);
    }

    public function orderAdmin(): OrderAdminService
    {
        return $this->orderAdmin ??= new OrderAdminService($this->ctx->db, $this->ctx->conf, $this->ctx->siteUrl(), $this->ctx->session);
    }

    public function paymentAdmin(): PaymentAdminService
    {
        return $this->paymentAdmin ??= new PaymentAdminService($this->ctx->db, $this->ctx->conf);
    }

    public function recycleCron(): RecycleCronService
    {
        return $this->recycleCron ??= new RecycleCronService($this->ctx->db);
    }

    public function shopAdmin(): ShopAdminService
    {
        return $this->shopAdmin ??= new ShopAdminService($this->ctx->db);
    }

    public function updateAdmin(): UpdateAdminService
    {
        return $this->updateAdmin ??= new UpdateAdminService($this->ctx->db);
    }

    public function withdrawalAdmin(): WithdrawalAdminService
    {
        return $this->withdrawalAdmin ??= new WithdrawalAdminService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->clientIp()
        );
    }

    public function trafficResetDiagnostic(): TrafficResetDiagnosticService
    {
        return $this->trafficResetDiagnostic ??= new TrafficResetDiagnosticService(
            $this->ctx->db,
            $this->ctx->conf
        );
    }

    public function userAdmin(): UserAdminService
    {
        return $this->userAdmin ??= new UserAdminService($this->ctx->db, $this->ctx->conf, $this->ctx->stor);
    }

    public function cardAdmin(): CardAdminService
    {
        return $this->cardAdmin ??= new CardAdminService($this->ctx->db);
    }

    public function messageAdmin(): MessageAdminService
    {
        return $this->messageAdmin ??= new MessageAdminService($this->ctx->db, $this->ctx->conf);
    }
}
