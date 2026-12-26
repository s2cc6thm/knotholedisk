<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Services;

use KnotholeDisk\File\GuestFileRepository;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\User\QuotaService;
use KnotholeDisk\User\UserCenterPageService;
use KnotholeDisk\User\UserContentService;
use KnotholeDisk\User\UserInboxService;
use KnotholeDisk\User\UserLoginService;
use KnotholeDisk\User\UserOAuthService;
use KnotholeDisk\User\UserRegistrationService;
use KnotholeDisk\User\UserWalletService;
use KnotholeDisk\WebDav\WebDavAccountRepository;
use KnotholeDisk\WebDav\WebDavAccountService;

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
    private ?GuestFileRepository $guestFiles = null;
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
            $this->ctx->siteUrl(),
            $this->ctx->session
        );
    }

    public function userContent(): UserContentService
    {
        return $this->userContent ??= new UserContentService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->stor,
            $this->ctx->clientIp(),
            $this->ctx->session
        );
    }

    public function userInbox(): UserInboxService
    {
        return $this->userInbox ??= new UserInboxService($this->ctx->db, $this->ctx->conf);
    }

    public function userLogin(): UserLoginService
    {
        return $this->userLogin ??= new UserLoginService($this->ctx->db, $this->ctx->passwordHash, $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''));
    }

    public function userOAuth(): UserOAuthService
    {
        return $this->userOAuth ??= new UserOAuthService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->siteUrl(),
            $this->ctx->passwordHash,
            $this->ctx->session,
            (string) ($this->ctx->conf['syskey'] ?? '')
        );
    }

    public function userRegistration(): UserRegistrationService
    {
        return $this->userRegistration ??= new UserRegistrationService(
            $this->ctx->db,
            $this->ctx->clientIp(),
            $this->ctx->session
        );
    }

    public function userWallet(): UserWalletService
    {
        return $this->userWallet ??= new UserWalletService($this->ctx->db, $this->ctx->conf);
    }

    public function guestFiles(): GuestFileRepository
    {
        return $this->guestFiles ??= new GuestFileRepository($this->ctx->db);
    }

    public function webDavAccounts(): WebDavAccountService
    {
        return $this->webDavAccounts ??= new WebDavAccountService(
            new WebDavAccountRepository($this->ctx->db),
            $this->ctx->services()->file()->folders(),
            $this->ctx->uid()
        );
    }
}
