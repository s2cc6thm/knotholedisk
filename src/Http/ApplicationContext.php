<?php

declare(strict_types=1);

namespace RainbowDrive\Http;

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\AuthContext;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageInterface;

final class ApplicationContext
{
    private ?ApplicationServices $services = null;

    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        public readonly Request $request,
        public readonly ConnectionInterface $db,
        public readonly array $conf,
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

    public function setting(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->conf) ? $this->conf[$key] : $default;
    }

    public function services(): ApplicationServices
    {
        return $this->services ??= new ApplicationServices($this);
    }
}
