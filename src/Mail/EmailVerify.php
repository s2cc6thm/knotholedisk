<?php

declare(strict_types=1);

namespace KnotholeDisk\Mail;

use Throwable;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Support\Http;

class EmailVerify
{
    private const CODE_LENGTH = 6;
    private const EXPIRE_TIME = 600;
    private const SEND_INTERVAL = 60;
    private const DAILY_LIMIT = 10;

    private EmailSender $emailSender;

    public function __construct(private ConnectionInterface $db, EmailSender $emailSender)
    {
        $this->emailSender = $emailSender;
    }

    public static function fromDatabase(ConnectionInterface $db): self
    {
        return new self($db, EmailSender::fromDatabase($db));
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);
    }

    public function sendCode(string $email, string $type, int $uid = 0, ?string $clientIp = null): array
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '邮箱格式不正确'];
        }

        if (!$this->emailSender->isReady()) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '邮件服务未配置或未启用'];
        }

        if (EmailCodeType::tryFrom($type) === null) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '无效的验证码类型'];
        }

        $resolvedIp = $clientIp !== null ? trim($clientIp) : Http::realIp();
        if ($resolvedIp === '') {
            $resolvedIp = '0.0.0.0';
        }

        if ($this->isSendingTooFrequent($email, $resolvedIp)) {
            $remaining = $this->getRemainingTime($email, $resolvedIp);
            return ['code' => ApiCode::ERROR->value, 'msg' => "发送过于频繁，请{$remaining}秒后再试"];
        }

        if ($this->isDailyLimitReached($email, $resolvedIp)) {
            return ['code' => ApiCode::ERROR->value, 'msg' => '今日发送次数已达上限，请明天再试'];
        }

        $code = $this->generateCode();
        $expireAt = date('Y-m-d H:i:s', time() + self::EXPIRE_TIME);

        $insertedId = 0;
        try {
            $inserted = $this->db->exec(
                'INSERT INTO kd_email_verify (email, code, type, uid, ip, expire_at, created_at)
                 VALUES (:email, :code, :type, :uid, :ip, :expire_at, NOW())',
                [
                    ':email' => $email,
                    ':code' => $code,
                    ':type' => $type,
                    ':uid' => $uid,
                    ':ip' => $resolvedIp,
                    ':expire_at' => $expireAt,
                ]
            );
            if ($inserted === false) {
                Logger::error('Email verification code insert failed: ' . (string) $this->db->error());
                return ['code' => ApiCode::ERROR->value, 'msg' => '验证码发送失败，请稍后重试'];
            }
            $insertedId = intval($this->db->lastInsertId());

            $sendResult = $this->emailSender->sendVerifyCode($email, $code, $type);
            if ($sendResult) {
                return ['code' => ApiCode::OK->value, 'msg' => '验证码已发送，请查收邮件'];
            }

            $this->discardCode($insertedId);
            Logger::error('Email verification send failed: ' . (string) $this->emailSender->getError());
            return ['code' => ApiCode::ERROR->value, 'msg' => '邮件发送失败，请检查邮箱配置后重试'];
        } catch (Throwable $e) {
            $this->discardCode($insertedId);
            Logger::error('Email verification send error: ' . $e->getMessage());
            return ['code' => ApiCode::ERROR->value, 'msg' => '验证码发送失败，请稍后重试'];
        }
    }

    private function discardCode(int $id): void
    {
        if ($id <= 0) {
            return;
        }
        try {
            $this->db->exec('DELETE FROM kd_email_verify WHERE id = :id', [':id' => $id]);
        } catch (Throwable $e) {
            Logger::error('Email verification rollback failed: ' . $e->getMessage());
        }
    }

    public function verifyCode(string $email, string $code, string $type, int $uid = 0): array
    {
        if ($email === '' || $code === '') {
            return ['code' => ApiCode::ERROR->value, 'msg' => '请填写完整信息'];
        }

        try {
            $record = $this->db->getRow(
                'SELECT * FROM kd_email_verify
                 WHERE email = :email AND code = :code AND type = :type AND uid = :uid AND is_used = 0
                 ORDER BY id DESC LIMIT 1',
                [
                    ':email' => $email,
                    ':code' => $code,
                    ':type' => $type,
                    ':uid' => $uid,
                ]
            );

            if ($record === false) {
                return ['code' => ApiCode::ERROR->value, 'msg' => '验证码错误或已失效'];
            }

            $expireTimestamp = strtotime((string) ($record['expire_at'] ?? ''));
            if ($expireTimestamp === false || $expireTimestamp < time()) {
                return ['code' => ApiCode::ERROR->value, 'msg' => '验证码已过期，请重新获取'];
            }

            $updated = $this->db->exec(
                'UPDATE kd_email_verify SET is_used = 1, used_at = NOW() WHERE id = :id',
                [':id' => $record['id']]
            );
            if ($updated === false) {
                Logger::error('Email verification status update failed: ' . (string) $this->db->error());
                return ['code' => ApiCode::ERROR->value, 'msg' => '验证码校验失败，请稍后重试'];
            }

            return ['code' => ApiCode::OK->value, 'msg' => '验证成功'];
        } catch (Throwable $e) {
            Logger::error('Email verification failed: ' . $e->getMessage());
            return ['code' => ApiCode::ERROR->value, 'msg' => '验证码校验失败，请稍后重试'];
        }
    }

    public function isEmailBoundByOther(string $email, int $excludeUid = 0): bool
    {
        try {
            $user = $this->db->getRow(
                'SELECT uid FROM kd_user WHERE email = :email AND uid != :uid LIMIT 1',
                [
                    ':email' => $email,
                    ':uid' => $excludeUid,
                ]
            );
            return $user !== false;
        } catch (Throwable) {
            return false;
        }
    }

    public function isEmailRegistered(string $email): bool
    {
        try {
            $count = $this->db->getColumn(
                'SELECT COUNT(*) FROM kd_user WHERE email = :email LIMIT 1',
                [':email' => $email]
            );
            return (int) $count > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private function isSendingTooFrequent(string $email, string $clientIp): bool
    {
        try {
            $lastSend = $this->db->getRow(
                sprintf(
                    'SELECT created_at FROM kd_email_verify
                     WHERE (email = :email OR ip = :ip)
                     AND created_at > DATE_SUB(NOW(), INTERVAL %d SECOND)
                     ORDER BY id DESC LIMIT 1',
                    self::SEND_INTERVAL
                ),
                [
                    ':email' => $email,
                    ':ip' => $clientIp,
                ]
            );
            return $lastSend !== false;
        } catch (Throwable) {
            return false;
        }
    }

    private function getRemainingTime(string $email, string $clientIp): int
    {
        try {
            $lastSend = $this->db->getRow(
                'SELECT UNIX_TIMESTAMP(created_at) as send_time FROM kd_email_verify
                 WHERE (email = :email OR ip = :ip)
                 ORDER BY id DESC LIMIT 1',
                [
                    ':email' => $email,
                    ':ip' => $clientIp,
                ]
            );

            if ($lastSend !== false) {
                $elapsed = time() - (int) ($lastSend['send_time'] ?? 0);
                return max(0, self::SEND_INTERVAL - $elapsed);
            }
            return 0;
        } catch (Throwable) {
            return self::SEND_INTERVAL;
        }
    }

    private function isDailyLimitReached(string $email, string $clientIp): bool
    {
        try {
            $count = $this->db->getColumn(
                'SELECT COUNT(*) FROM kd_email_verify
                 WHERE (email = :email OR ip = :ip)
                 AND DATE(created_at) = CURDATE()',
                [
                    ':email' => $email,
                    ':ip' => $clientIp,
                ]
            );
            return (int) $count >= self::DAILY_LIMIT;
        } catch (Throwable) {
            return false;
        }
    }

    public function cleanupExpiredCodes(int $days = 7): int
    {
        try {
            $result = $this->db->execAffected(
                sprintf(
                    'DELETE FROM kd_email_verify WHERE expire_at < DATE_SUB(NOW(), INTERVAL %d DAY)',
                    max(0, $days)
                )
            );
            return $result !== false ? $result : 0;
        } catch (Throwable) {
            return 0;
        }
    }
}
