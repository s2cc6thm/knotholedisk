<?php

declare(strict_types=1);

namespace KnotholeDisk\Http;

use KnotholeDisk\Http\Services\AdminServices;
use KnotholeDisk\Http\Services\BillingServices;
use KnotholeDisk\Http\Services\FileServices;
use KnotholeDisk\Http\Services\UserServices;

final class ApplicationServices
{
    private ?FileServices $file = null;
    private ?UserServices $user = null;
    private ?AdminServices $admin = null;
    private ?BillingServices $billing = null;

    public function __construct(private ApplicationContext $ctx)
    {
    }

    public function file(): FileServices
    {
        return $this->file ??= new FileServices($this->ctx);
    }

    public function user(): UserServices
    {
        return $this->user ??= new UserServices($this->ctx);
    }

    public function admin(): AdminServices
    {
        return $this->admin ??= new AdminServices($this->ctx);
    }

    public function billing(): BillingServices
    {
        return $this->billing ??= new BillingServices($this->ctx);
    }
}
