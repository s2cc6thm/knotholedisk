<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

final class AccountProfileService
{
    /**
     * @param array<string, mixed>|null $authUser
     */
    public function __construct(
        private ApiAuthService $auth,
        private int $uid,
        private ?array $authUser
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        $user = $this->authUser ?? [];
        return [
            'uid' => $this->uid,
            'username' => (string) ($user['username'] ?? ''),
            'nickname' => (string) ($user['nickname'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'level' => intval($user['level'] ?? 0),
            'enable' => intval($user['enable'] ?? 0),
            'addtime' => $user['addtime'] ?? null,
            'lasttime' => $user['lasttime'] ?? null,
            'loginip' => (string) ($user['loginip'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function accountUpdate(ApiInput $input): array
    {
        return $this->auth->updateAccount($this->uid, $input);
    }

    /**
     * @return array<string, mixed>
     */
    public function accountChangePassword(ApiInput $input): array
    {
        return $this->auth->changePassword($this->uid, $input);
    }
}
