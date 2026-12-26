<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Services;

use KnotholeDisk\Billing\CardRedemptionRepository;
use KnotholeDisk\Billing\CardService;
use KnotholeDisk\Billing\FilePaymentRepository;
use KnotholeDisk\Billing\ShopHelper;
use KnotholeDisk\Billing\ShopOrderRepository;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\Http\Pay\DelaySubmitService;
use KnotholeDisk\Http\Pay\FilePaymentEntryService;
use KnotholeDisk\Http\Pay\FilePaymentNotifyService;
use KnotholeDisk\Http\Pay\PaymentCheckoutService;
use KnotholeDisk\Http\Pay\PaymentNotifyService;
use KnotholeDisk\User\WalletService;

final class BillingServices
{
    private ?WalletService $wallet = null;
    private ?CardService $cardService = null;
    private ?ShopHelper $shopHelper = null;
    private ?ShopOrderRepository $shopOrders = null;
    private ?FilePaymentRepository $filePaymentOrders = null;
    private ?CardRedemptionRepository $cardRedemptions = null;
    private ?PaymentCheckoutService $paymentCheckout = null;
    private ?DelaySubmitService $delaySubmit = null;
    private ?FilePaymentEntryService $filePaymentEntry = null;
    private ?PaymentNotifyService $paymentNotify = null;
    private ?FilePaymentNotifyService $filePaymentNotify = null;

    public function __construct(private ApplicationContext $ctx)
    {
    }

    public function wallet(): WalletService
    {
        return $this->wallet ??= new WalletService($this->ctx->db);
    }

    public function cards(): CardService
    {
        return $this->cardService ??= new CardService($this->ctx->db);
    }

    public function shopHelper(): ShopHelper
    {
        return $this->shopHelper ??= new ShopHelper($this->ctx->db, $this->ctx->conf);
    }

    public function shopOrders(): ShopOrderRepository
    {
        return $this->shopOrders ??= new ShopOrderRepository($this->ctx->db);
    }

    public function filePaymentOrders(): FilePaymentRepository
    {
        return $this->filePaymentOrders ??= new FilePaymentRepository($this->ctx->db);
    }

    public function cardRedemptions(): CardRedemptionRepository
    {
        return $this->cardRedemptions ??= new CardRedemptionRepository($this->ctx->db);
    }

    public function paymentCheckout(): PaymentCheckoutService
    {
        return $this->paymentCheckout ??= new PaymentCheckoutService($this->ctx->db, $this->ctx->conf, $this->ctx->siteUrl());
    }

    public function delaySubmit(): DelaySubmitService
    {
        $userRow = $this->ctx->auth->userRow();
        $username = (string) ($userRow['username'] ?? '');
        return $this->delaySubmit ??= new DelaySubmitService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->session,
            $username
        );
    }

    public function filePaymentEntry(): FilePaymentEntryService
    {
        return $this->filePaymentEntry ??= new FilePaymentEntryService($this->ctx->db, $this->ctx->conf, $this->ctx->siteUrl(), $this->ctx->session);
    }

    public function paymentNotify(): PaymentNotifyService
    {
        return $this->paymentNotify ??= new PaymentNotifyService($this->ctx->db, $this->ctx->conf, $this->ctx->siteUrl());
    }

    public function filePaymentNotify(): FilePaymentNotifyService
    {
        return $this->filePaymentNotify ??= new FilePaymentNotifyService($this->ctx->db, $this->ctx->conf, $this->ctx->siteUrl(), $this->ctx->session);
    }
}
