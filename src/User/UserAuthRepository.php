<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Database\ConnectionInterface;

final class UserAuthRepository
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function userByUsername(string $username): ?UserRecord
    {
        $row = $this->db->getRow('SELECT * FROM pre_user WHERE username=:username LIMIT 1', [':username' => $username]);
        return is_array($row) ? UserRecord::fromRow($row) : null;
    }

    public function userByOpenId(string $type, string $openid): ?UserRecord
    {
        $column = $type === 'wx' ? 'wx_openid' : 'qq_openid';
        $row = $this->db->getRow(
            sprintf('SELECT * FROM pre_user WHERE %s=:openid LIMIT 1', $column),
            [':openid' => $openid]
        );
        return is_array($row) ? UserRecord::fromRow($row) : null;
    }

    public function usernameExists(string $username): bool
    {
        return intval($this->db->getColumn(
            'SELECT COUNT(*) FROM pre_user WHERE username=:username',
            [':username' => $username]
        )) > 0;
    }

    public function socialOpenIdExists(string $type, string $openid): bool
    {
        $column = $type === 'wx' ? 'wx_openid' : 'qq_openid';
        return intval($this->db->getColumn(
            sprintf('SELECT COUNT(*) FROM pre_user WHERE %s=:openid', $column),
            [':openid' => $openid]
        )) > 0;
    }

    public function clearBan(int $uid): void
    {
        $this->db->exec('UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid', [':uid' => $uid]);
    }

    public function updateUserLogin(int $uid, string $ip): void
    {
        $this->db->exec(
            'UPDATE pre_user SET loginip=:loginip, login_count=login_count+1, lasttime=NOW() WHERE uid=:uid',
            [':loginip' => $ip, ':uid' => $uid]
        );
    }

    public function createQuickUser(
        string $username,
        string $passwordHash,
        string $nickname,
        string $openid,
        bool $isWx,
        string $faceimg,
        string $ip
    ): int {
        $result = $this->db->exec(
            'INSERT INTO pre_user (username, password, nickname, qq_openid, wx_openid, faceimg, enable, regip, loginip, addtime, lasttime) VALUES (:username, :password, :nickname, :qq_openid, :wx_openid, :faceimg, 1, :regip, :regip, NOW(), NOW())',
            [
                ':username' => $username,
                ':password' => $passwordHash,
                ':nickname' => $nickname,
                ':qq_openid' => $isWx ? null : $openid,
                ':wx_openid' => $isWx ? $openid : null,
                ':faceimg' => $faceimg,
                ':regip' => $ip,
            ]
        );
        return $result === false ? 0 : intval($this->db->lastInsertId());
    }

    public function createRegisteredUser(
        string $username,
        string $passwordHash,
        string $email,
        string $nickname,
        string $ip
    ): bool {
        return $this->db->exec(
            'INSERT INTO `pre_user` (`username`, `password`, `email`, `nickname`, `enable`, `regip`, `loginip`, `addtime`, `lasttime`) VALUES (:username, :password, :email, :nickname, 1, :regip, :regip, NOW(), NOW())',
            [
                ':username' => $username,
                ':password' => $passwordHash,
                ':email' => $email,
                ':nickname' => $nickname,
                ':regip' => $ip,
            ]
        ) !== false;
    }

    public function bindSocial(int $uid, string $type, string $openid, string $faceimg): bool
    {
        $column = $type === 'wx' ? 'wx_openid' : 'qq_openid';
        return $this->db->exec(
            sprintf('UPDATE pre_user SET %s=:openid, faceimg=:faceimg WHERE uid=:uid', $column),
            [':openid' => $openid, ':faceimg' => $faceimg, ':uid' => $uid]
        ) !== false;
    }

    public function claimFilesByIds(int $uid, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $params = [':uid' => $uid];
        $placeholders = [];
        foreach (array_values($ids) as $index => $fileId) {
            $key = ':id' . $index;
            $placeholders[] = $key;
            $params[$key] = intval($fileId);
        }
        $this->db->exec(
            'UPDATE pre_file SET uid=:uid WHERE id IN (' . implode(',', $placeholders) . ') AND uid=0',
            $params
        );
    }

    public function claimFilesByGuestToken(int $uid, string $guestToken): void
    {
        if ($guestToken === '') {
            return;
        }
        $this->db->exec(
            'UPDATE pre_file SET uid=:uid WHERE guest_token=:token AND uid=0',
            [':uid' => $uid, ':token' => $guestToken]
        );
    }
}
