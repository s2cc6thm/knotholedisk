<?php

declare(strict_types=1);

namespace KnotholeDisk\Http;

use KnotholeDisk\Core\App;
use KnotholeDisk\Core\Auth;
use KnotholeDisk\Core\AuthContext;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\Security\CsrfGuard;

final class ApplicationContext
{
    private ?ApplicationServices $services = null;
    private ?CsrfGuard $csrf = null;

    public function __construct(
        public readonly Request $request,
        public readonly ConnectionInterface $db,
        public array $conf,
        public readonly StorageInterface $stor,
        public readonly AuthContext $auth,
        public readonly SessionStoreInterface $session,
        public readonly string $passwordHash
    ) {
    }

    public static function fromRuntime(): self
    {
        return new self(
            App::request(),
            App::db(),
            App::conf(),
            App::stor(),
            Auth::context(),
            App::session(),
            App::passwordHash()
        );
    }

    public function uid(): int
    {
        return $this->auth->userId();
    }

    public function isLoggedIn(): bool
    {
        return $this->auth->isUser();
    }

    public function isAdmin(): bool
    {
        return $this->auth->isAdmin();
    }

    public function clientIp(): string
    {
        return $this->request->clientIp;
    }

    public function siteUrl(): string
    {
        return $this->request->siteUrl;
    }

    public function setSetting(string $key, mixed $value): void
    {
        $this->conf[$key] = $value;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->conf) ? $this->conf[$key] : $default;
    }

    public function services(): ApplicationServices
    {
        return $this->services ??= new ApplicationServices($this);
    }

    public function csrf(): CsrfGuard
    {
        return $this->csrf ??= new CsrfGuard($this->request, $this->session);
    }
}
