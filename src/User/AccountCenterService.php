<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

use KnotholeDisk\Billing\CardService;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Mail\EmailVerify;
use KnotholeDisk\Support\Http;
use KnotholeDisk\User\Input\UserCenterUpdateInput;

final class AccountCenterService
{
    private SessionStoreInterface $session;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private int $uid,
        private UserRecord $user,
        private bool $emailEnabled,
        SessionStoreInterface $session,
        private ?string $clientIp = null
    ) {
        $this->session = $session;
    }

    public function handleAction(string $action, UserCenterUpdateInput $input): array
    {
        return match ($action) {
            'update_profile' => $this->updateProfile($input),
            'change_password' => $this->changePassword($input),
            'bind_social' => $this->bindSocial($input),
            'unbind_social' => $this->unbindSocial($input),
            'send_bind_code' => $this->sendBindCode($input),
            'bind_email' => $this->bindEmail($input),
            'send_unbind_code' => $this->sendUnbindCode($input),
            'unbind_email' => $this->unbindEmail($input),
            'redeem_card' => $this->redeemCard($input),
            'get_resource' => $this->getResource(),
            default => ['code' => -1, 'msg' => '未知操作'],
        };
    }

    private function updateProfile(UserCenterUpdateInput $input): array
    {
        $nickname = trim($input->nickname);
        $email = trim($input->email);

        if ($nickname === '') {
            return ['code' => -1, 'msg' => '昵称不能为空'];
        }
        if (mb_strlen($nickname, 'UTF-8') > 20) {
            return ['code' => -1, 'msg' => '昵称不能超过20个字符'];
        }
        if ($this->emailEnabled) {
            if ($email !== '' && $email !== $this->user->email) {
                return ['code' => -1, 'msg' => '邮箱需前往“账号安全”通过邮箱验证码绑定或换绑'];
            }
            $result = $this->db->exec('UPDATE kd_user SET nickname=:nickname WHERE uid=:uid', [
                ':nickname' => $nickname,
                ':uid' => $this->uid,
            ]);
            if ($result !== false) {
                return ['code' => 0, 'msg' => '资料更新成功'];
            }
            return ['code' => -1, 'msg' => '更新失败，请稍后重试'];
        }
        $emailToSave = $email !== '' ? $email : $this->user->email;
        if ($emailToSave !== '' && !filter_var($emailToSave, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        if ($emailToSave !== '' && $emailToSave !== $this->user->email) {
            if ($this->db->getRow('SELECT uid FROM kd_user WHERE email=:email AND uid!=:uid LIMIT 1', [':email' => $emailToSave, ':uid' => $this->uid])) {
                return ['code' => -1, 'msg' => '邮箱已被其他用户使用'];
            }
        }

        $result = $this->db->exec('UPDATE kd_user SET nickname=:nickname, email=:email WHERE uid=:uid', [
            ':nickname' => $nickname,
            ':email' => $emailToSave,
            ':uid' => $this->uid,
        ]);

        if ($result !== false) {
            return ['code' => 0, 'msg' => '资料更新成功'];
        }
        return ['code' => -1, 'msg' => '更新失败，请稍后重试'];
    }

    private function changePassword(UserCenterUpdateInput $input): array
    {
        $oldPassword = $input->oldPassword;
        $newPassword = $input->newPassword;
        $confirmPassword = $input->confirmPassword;

        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            return ['code' => -1, 'msg' => '请填写完整密码信息'];
        }
        if (!password_verify($oldPassword, $this->user->passwordHash)) {
            return ['code' => -1, 'msg' => '原密码错误'];
        }
        if (strlen($newPassword) < 6) {
            return ['code' => -1, 'msg' => '新密码长度不能少于6位'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['code' => -1, 'msg' => '两次输入的新密码不一致'];
        }

        $result = $this->db->exec('UPDATE kd_user SET password=:password WHERE uid=:uid', [
            ':password' => password_hash($newPassword, PASSWORD_DEFAULT),
            ':uid' => $this->uid,
        ]);

        if ($result !== false) {
            $this->session->setCookie('user_token', '', [
                'expires' => time() - 1,
                'path' => '/',
                'secure' => Http::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            return ['code' => 0, 'msg' => '密码修改成功，请重新登录', 'redirect' => 'login.php'];
        }
        return ['code' => -1, 'msg' => '密码修改失败，请稍后重试'];
    }

    private function bindSocial(UserCenterUpdateInput $input): array
    {
        $type = $input->socialType;
        if (!in_array($type, ['qq', 'wx'], true)) {
            return ['code' => -1, 'msg' => '无效的第三方类型'];
        }
        $bound = $type === 'qq' ? $this->user->qqOpenid : $this->user->wxOpenid;
        if ($bound !== '') {
            return ['code' => -1, 'msg' => '您已经绑定了该账号'];
        }
        $this->session->set('bind_mode', 'bind');
        return ['code' => 0, 'msg' => '准备绑定', 'action' => 'redirect', 'type' => $type];
    }

    private function unbindSocial(UserCenterUpdateInput $input): array
    {
        $type = $input->socialType;
        if (!in_array($type, ['qq', 'wx'], true)) {
            return ['code' => -1, 'msg' => '无效的第三方类型'];
        }
        $bound = $type === 'qq' ? $this->user->qqOpenid : $this->user->wxOpenid;
        if ($bound === '') {
            return ['code' => -1, 'msg' => '您尚未绑定该账号'];
        }
        $sql = $type === 'qq'
            ? 'UPDATE kd_user SET qq_openid=NULL WHERE uid=:uid'
            : 'UPDATE kd_user SET wx_openid=NULL WHERE uid=:uid';
        $result = $this->db->exec($sql, [':uid' => $this->uid]);
        if ($result !== false) {
            return ['code' => 0, 'msg' => '解绑成功'];
        }
        return ['code' => -1, 'msg' => '解绑失败，请稍后重试'];
    }

    private function sendBindCode(UserCenterUpdateInput $input): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim($input->email);
        if ($email === '') {
            return ['code' => -1, 'msg' => '请输入邮箱地址'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        $emailVerify = EmailVerify::fromDatabase($this->db);
        if ($emailVerify->isEmailBoundByOther($email, $this->uid)) {
            return ['code' => -1, 'msg' => '该邮箱已被其他用户绑定'];
        }
        return (array) $emailVerify->sendCode($email, 'bind', $this->uid, $this->clientIp ?? Http::realIp());
    }

    private function bindEmail(UserCenterUpdateInput $input): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim($input->email);
        $code = trim($input->code);
        if ($email === '' || $code === '') {
            return ['code' => -1, 'msg' => '请填写完整信息'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        $emailVerify = EmailVerify::fromDatabase($this->db);
        if ($emailVerify->isEmailBoundByOther($email, $this->uid)) {
            return ['code' => -1, 'msg' => '该邮箱已被其他用户绑定'];
        }
        $verifyResult = $emailVerify->verifyCode($email, $code, 'bind', $this->uid);
        if (($verifyResult['code'] ?? -1) !== 0) {
            return ['code' => -1, 'msg' => '验证码错误或已过期'];
        }
        $result = $this->db->exec('UPDATE kd_user SET email=:email WHERE uid=:uid', [':email' => $email, ':uid' => $this->uid]);
        if ($result !== false) {
            return ['code' => 0, 'msg' => '邮箱绑定成功'];
        }
        return ['code' => -1, 'msg' => '邮箱绑定失败，请稍后重试'];
    }

    private function sendUnbindCode(UserCenterUpdateInput $input): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim($input->email);
        if ($email === '') {
            return ['code' => -1, 'msg' => '请输入邮箱地址'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        if ($email !== $this->user->email) {
            return ['code' => -1, 'msg' => '请输入您当前绑定的邮箱地址'];
        }
        $emailVerify = EmailVerify::fromDatabase($this->db);
        return (array) $emailVerify->sendCode($email, 'unbind', $this->uid, $this->clientIp ?? Http::realIp());
    }

    private function unbindEmail(UserCenterUpdateInput $input): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim($input->email);
        $code = trim($input->code);
        if ($email === '' || $code === '') {
            return ['code' => -1, 'msg' => '请填写完整信息'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        if ($email !== $this->user->email) {
            return ['code' => -1, 'msg' => '请输入您当前绑定的邮箱地址'];
        }
        $emailVerify = EmailVerify::fromDatabase($this->db);
        $verifyResult = $emailVerify->verifyCode($email, $code, 'unbind', $this->uid);
        if (($verifyResult['code'] ?? -1) !== 0) {
            return ['code' => -1, 'msg' => '验证码错误或已过期'];
        }
        $result = $this->db->exec("UPDATE kd_user SET email='' WHERE uid=:uid", [':uid' => $this->uid]);
        if ($result !== false) {
            return ['code' => 0, 'msg' => '邮箱解绑成功'];
        }
        return ['code' => -1, 'msg' => '邮箱解绑失败，请稍后重试'];
    }

    private function redeemCard(UserCenterUpdateInput $input): array
    {
        $cardCode = trim($input->cardCode);
        if ($cardCode === '') {
            return ['code' => -1, 'msg' => '请输入卡密代码'];
        }
        $redeemResult = (new CardService($this->db))->redeemCardResult($cardCode, $this->uid);
        $result = $redeemResult->toArray();
        if ($redeemResult->isSucceeded()) {
            $summary = (new QuotaService($this->db, $this->conf))->resourceSummary($this->uid);
            if ($summary !== null) {
                $result['resource_info'] = $summary->toArray();
            }
        }
        return $result;
    }

    private function getResource(): array
    {
        $summary = (new QuotaService($this->db, $this->conf))->resourceSummary($this->uid);
        if ($summary !== null) {
            return ['code' => 0, 'data' => $summary->toArray()];
        }
        return ['code' => -1, 'msg' => '无法获取资源信息'];
    }
}
