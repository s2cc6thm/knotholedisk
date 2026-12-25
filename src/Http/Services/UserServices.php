<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Services;

use RainbowDrive\File\FolderRepository;
use RainbowDrive\File\GuestTourRepository;
use RainbowDrive\Http\ApplicationContext;
use RainbowDrive\User\QuotaService;
use RainbowDrive\User\UserCenterPageService;
use RainbowDrive\User\UserContentService;
use RainbowDrive\User\UserInboxService;
use RainbowDrive\User\UserLoginService;
use RainbowDrive\User\UserOAuthService;
use RainbowDrive\User\UserRegistrationService;
use RainbowDrive\User\UserWalletService;
use RainbowDrive\WebDav\WebDavAccountRepository;
use RainbowDrive\WebDav\WebDavAccountService;

final class UserServices
{
    private ?QuotaService $quota = null;
    private ?UserCenterPageService $userCenterPage = null;
    private ?UserContentService $userContent = null;
    private ?UserInboxService $userInbox = null;
    private ?UserLoginService $userLogin = null;
    private ?UserOAuthService $userOAuth = null;
    private ?UserRegistrationService $userRegistration = null;
    private ?UserWalletService $userWallet = null;
    private ?GuestTourRepository $guestTour = null;
    private ?WebDavAccountService $webDavAccounts = null;

    public function __construct(private ApplicationContext $ctx)
    {
    }

    public function quota(): QuotaService
    {
        return $this->quota ??= new QuotaService($this->ctx->db, $this->ctx->conf);
    }

    public function userCenterPage(): UserCenterPageService
    {
        return $this->userCenterPage ??= new UserCenterPageService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->siteUrl()
        );
    }

    public function userContent(): UserContentService
    {
        return $this->userContent ??= new UserContentService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->stor,
            $this->ctx->clientIp()
        );
    }

    public function userInbox(): UserInboxService
    {
        return $this->userInbox ??= new UserInboxService($this->ctx->db, $this->ctx->conf);
    }

    public function userLogin(): UserLoginService
    {
        return $this->userLogin ??= new UserLoginService($this->ctx->db, $this->ctx->passwordHash);
    }

    public function userOAuth(): UserOAuthService
    {
        return $this->userOAuth ??= new UserOAuthService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->siteUrl(),
            $this->ctx->passwordHash,
            $this->ctx->session
        );
    }

    public function userRegistration(): UserRegistrationService
    {
        return $this->userRegistration ??= new UserRegistrationService(
            $this->ctx->db,
            $this->ctx->clientIp()
        );
    }

    public function userWallet(): UserWalletService
    {
        return $this->userWallet ??= new UserWalletService($this->ctx->db, $this->ctx->conf);
    }

    public function guestTour(): GuestTourRepository
    {
        return $this->guestTour ??= new GuestTourRepository($this->ctx->db);
    }

    public function webDavAccounts(): WebDavAccountService
    {
        return $this->webDavAccounts ??= new WebDavAccountService(
            new WebDavAccountRepository($this->ctx->db),
            new FolderRepository($this->ctx->db),
            $this->ctx->uid()
        );
    }
}
