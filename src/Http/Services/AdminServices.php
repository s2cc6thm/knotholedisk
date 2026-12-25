<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Services;

use RainbowDrive\Admin\AdminLoginService;
use RainbowDrive\Admin\AnnouncementAdminService;
use RainbowDrive\Admin\CardAdminService;
use RainbowDrive\Admin\DashboardAdminService;
use RainbowDrive\Admin\EmailAdminService;
use RainbowDrive\Admin\IpBanAdminService;
use RainbowDrive\Admin\MessageAdminService;
use RainbowDrive\Admin\OperationsAdminService;
use RainbowDrive\Admin\OrderAdminService;
use RainbowDrive\Admin\PaymentAdminService;
use RainbowDrive\Admin\RecycleCronService;
use RainbowDrive\Admin\SettingsAdminService;
use RainbowDrive\Admin\ShopAdminService;
use RainbowDrive\Admin\TrafficAdminService;
use RainbowDrive\Admin\TrafficResetDiagnosticService;
use RainbowDrive\Admin\UpdateAdminService;
use RainbowDrive\Admin\UserAdminService;
use RainbowDrive\Admin\WithdrawalAdminService;
use RainbowDrive\Http\ApplicationContext;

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
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->passwordHash
        );
    }

    public function settingsAdmin(): SettingsAdminService
    {
        return $this->settingsAdmin ??= new SettingsAdminService($this->ctx->db);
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
        return $this->orderAdmin ??= new OrderAdminService($this->ctx->db, $this->ctx->conf);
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
        return $this->userAdmin ??= new UserAdminService($this->ctx->db, $this->ctx->conf);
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
