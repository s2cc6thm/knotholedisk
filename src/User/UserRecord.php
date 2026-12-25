<?php

declare(strict_types=1);

namespace RainbowDrive\User;

final class UserRecord
{
    public function __construct(
        public readonly int $uid,
        public readonly string $username,
        public readonly string $nickname,
        public readonly string $email,
        public readonly string $passwordHash,
        public readonly string $faceimg,
        public readonly int $level,
        public readonly int $enable,
        public readonly ?string $banUntil,
        public readonly int $uStorageQuota,
        public readonly int $uTrafficQuota,
        public readonly int $storageUsed,
        public readonly int $trafficUsed,
        public readonly ?string $lastTrafficResetTime,
        public readonly string $qqOpenid,
        public readonly string $wxOpenid,
        public readonly string $addtime,
        public readonly string $lasttime,
        public readonly string $regip
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            uid: (int) ($row['uid'] ?? 0),
            username: (string) ($row['username'] ?? ''),
            nickname: (string) ($row['nickname'] ?? ''),
            email: (string) ($row['email'] ?? ''),
            passwordHash: (string) ($row['password'] ?? ''),
            faceimg: (string) ($row['faceimg'] ?? ''),
            level: (int) ($row['level'] ?? 0),
            enable: (int) ($row['enable'] ?? 0),
            banUntil: isset($row['ban_until']) && (string) $row['ban_until'] !== '' ? (string) $row['ban_until'] : null,
            uStorageQuota: (int) ($row['u_storage_quota'] ?? 0),
            uTrafficQuota: (int) ($row['u_traffic_quota'] ?? 0),
            storageUsed: (int) ($row['storage_used'] ?? 0),
            trafficUsed: (int) ($row['traffic_used'] ?? 0),
            lastTrafficResetTime: isset($row['last_traffic_reset_time']) && (string) $row['last_traffic_reset_time'] !== '' ? (string) $row['last_traffic_reset_time'] : null,
            qqOpenid: (string) ($row['qq_openid'] ?? ''),
            wxOpenid: (string) ($row['wx_openid'] ?? ''),
            addtime: (string) ($row['addtime'] ?? ''),
            lasttime: (string) ($row['lasttime'] ?? ''),
            regip: (string) ($row['regip'] ?? '')
        );
    }

    public function isEnabled(): bool
    {
        return $this->enable === 1;
    }

    public function toArray(): array
    {
        return [
            'uid' => $this->uid,
            'username' => $this->username,
            'nickname' => $this->nickname,
            'email' => $this->email,
            'faceimg' => $this->faceimg,
            'level' => $this->level,
            'enable' => $this->enable,
            'ban_until' => $this->banUntil,
            'u_storage_quota' => $this->uStorageQuota,
            'u_traffic_quota' => $this->uTrafficQuota,
            'storage_used' => $this->storageUsed,
            'traffic_used' => $this->trafficUsed,
            'last_traffic_reset_time' => $this->lastTrafficResetTime,
            'qq_openid' => $this->qqOpenid,
            'wx_openid' => $this->wxOpenid,
            'addtime' => $this->addtime,
            'lasttime' => $this->lasttime,
            'regip' => $this->regip,
        ];
    }
}
