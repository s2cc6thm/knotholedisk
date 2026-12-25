<?php

declare(strict_types=1);

namespace RainbowDrive\User;

use RainbowDrive\Billing\CardService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Support\Http;
use RainbowDrive\Mail\EmailVerify;
use RainbowDrive\Support\Security;

final class AccountCenterService
{
    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private int $uid,
        private array $userRow,
        private bool $emailEnabled
    ) {
    }

    public function handleAction(string $action, array $post): array
    {
        return match ($action) {
            'update_profile' => $this->updateProfile($post),
            'change_password' => $this->changePassword($post),
            'bind_social' => $this->bindSocial($post),
            'unbind_social' => $this->unbindSocial($post),
            'send_bind_code' => $this->sendBindCode($post),
            'bind_email' => $this->bindEmail($post),
            'send_unbind_code' => $this->sendUnbindCode($post),
            'unbind_email' => $this->unbindEmail($post),
            'redeem_card' => $this->redeemCard($post),
            'get_resource' => $this->getResource(),
            default => ['code' => -1, 'msg' => '未知操作'],
        };
    }

    private function updateProfile(array $post): array
    {
        $nickname = trim((string) ($post['nickname'] ?? ''));
        $email = trim((string) ($post['email'] ?? ''));

        if ($nickname === '') {
            return ['code' => -1, 'msg' => '昵称不能为空'];
        }
        if (mb_strlen($nickname, 'UTF-8') > 20) {
            return ['code' => -1, 'msg' => '昵称不能超过20个字符'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        if ($email !== '' && $email !== (string) ($this->userRow['email'] ?? '')) {
            if ($this->db->getRow('SELECT uid FROM pre_user WHERE email=:email AND uid!=:uid LIMIT 1', [':email' => $email, ':uid' => $this->uid])) {
                return ['code' => -1, 'msg' => '邮箱已被其他用户使用'];
            }
        }

        $result = $this->db->exec('UPDATE pre_user SET nickname=:nickname, email=:email WHERE uid=:uid', [
            ':nickname' => $nickname,
            ':email' => $email,
            ':uid' => $this->uid,
        ]);

        if ($result !== false) {
            return ['code' => 0, 'msg' => '资料更新成功', 'new_csrf' => Security::csrfToken()];
        }
        return ['code' => -1, 'msg' => '更新失败，请稍后重试'];
    }

    private function changePassword(array $post): array
    {
        $oldPassword = (string) ($post['old_password'] ?? '');
        $newPassword = (string) ($post['new_password'] ?? '');
        $confirmPassword = (string) ($post['confirm_password'] ?? '');

        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            return ['code' => -1, 'msg' => '请填写完整密码信息'];
        }
        if (!password_verify($oldPassword, (string) ($this->userRow['password'] ?? ''))) {
            return ['code' => -1, 'msg' => '原密码错误'];
        }
        if (strlen($newPassword) < 6) {
            return ['code' => -1, 'msg' => '新密码长度不能少于6位'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['code' => -1, 'msg' => '两次输入的新密码不一致'];
        }

        $result = $this->db->exec('UPDATE pre_user SET password=:password WHERE uid=:uid', [
            ':password' => password_hash($newPassword, PASSWORD_DEFAULT),
            ':uid' => $this->uid,
        ]);

        if ($result !== false) {
            setcookie('user_token', '', [
                'expires' => time() - 1,
                'path' => '/',
                'secure' => Http::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            return ['code' => 0, 'msg' => '密码修改成功，请重新登录', 'redirect' => 'login.php', 'new_csrf' => Security::csrfToken()];
        }
        return ['code' => -1, 'msg' => '密码修改失败，请稍后重试'];
    }

    private function bindSocial(array $post): array
    {
        $type = (string) ($post['social_type'] ?? '');
        if (!in_array($type, ['qq', 'wx'], true)) {
            return ['code' => -1, 'msg' => '无效的第三方类型'];
        }
        $field = $type . '_openid';
        if (!empty($this->userRow[$field])) {
            return ['code' => -1, 'msg' => '您已经绑定了该账号'];
        }
        $_SESSION['bind_mode'] = 'bind';
        return ['code' => 0, 'msg' => '准备绑定', 'action' => 'redirect', 'type' => $type];
    }

    private function unbindSocial(array $post): array
    {
        $type = (string) ($post['social_type'] ?? '');
        if (!in_array($type, ['qq', 'wx'], true)) {
            return ['code' => -1, 'msg' => '无效的第三方类型'];
        }
        $field = $type === 'qq' ? 'qq_openid' : 'wx_openid';
        if (empty($this->userRow[$field])) {
            return ['code' => -1, 'msg' => '您尚未绑定该账号'];
        }
        $sql = $type === 'qq'
            ? 'UPDATE pre_user SET qq_openid=NULL WHERE uid=:uid'
            : 'UPDATE pre_user SET wx_openid=NULL WHERE uid=:uid';
        $result = $this->db->exec($sql, [':uid' => $this->uid]);
        if ($result !== false) {
            return ['code' => 0, 'msg' => '解绑成功', 'new_csrf' => Security::csrfToken()];
        }
        return ['code' => -1, 'msg' => '解绑失败，请稍后重试'];
    }

    private function sendBindCode(array $post): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim((string) ($post['email'] ?? ''));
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
        return (array) $emailVerify->sendCode($email, 'bind', $this->uid);
    }

    private function bindEmail(array $post): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim((string) ($post['email'] ?? ''));
        $code = trim((string) ($post['code'] ?? ''));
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
        $result = $this->db->exec('UPDATE pre_user SET email=:email WHERE uid=:uid', [':email' => $email, ':uid' => $this->uid]);
        if ($result !== false) {
            return ['code' => 0, 'msg' => '邮箱绑定成功', 'new_csrf' => Security::csrfToken()];
        }
        return ['code' => -1, 'msg' => '邮箱绑定失败，请稍后重试'];
    }

    private function sendUnbindCode(array $post): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim((string) ($post['email'] ?? ''));
        if ($email === '') {
            return ['code' => -1, 'msg' => '请输入邮箱地址'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        if ($email !== (string) ($this->userRow['email'] ?? '')) {
            return ['code' => -1, 'msg' => '请输入您当前绑定的邮箱地址'];
        }
        $emailVerify = EmailVerify::fromDatabase($this->db);
        return (array) $emailVerify->sendCode($email, 'unbind', $this->uid);
    }

    private function unbindEmail(array $post): array
    {
        if (!$this->emailEnabled) {
            return ['code' => -1, 'msg' => '邮件功能未启用'];
        }
        $email = trim((string) ($post['email'] ?? ''));
        $code = trim((string) ($post['code'] ?? ''));
        if ($email === '' || $code === '') {
            return ['code' => -1, 'msg' => '请填写完整信息'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['code' => -1, 'msg' => '邮箱格式不正确'];
        }
        if ($email !== (string) ($this->userRow['email'] ?? '')) {
            return ['code' => -1, 'msg' => '请输入您当前绑定的邮箱地址'];
        }
        $emailVerify = EmailVerify::fromDatabase($this->db);
        $verifyResult = $emailVerify->verifyCode($email, $code, 'unbind', $this->uid);
        if (($verifyResult['code'] ?? -1) !== 0) {
            return ['code' => -1, 'msg' => '验证码错误或已过期'];
        }
        $result = $this->db->exec("UPDATE pre_user SET email='' WHERE uid=:uid", [':uid' => $this->uid]);
        if ($result !== false) {
            return ['code' => 0, 'msg' => '邮箱解绑成功', 'new_csrf' => Security::csrfToken()];
        }
        return ['code' => -1, 'msg' => '邮箱解绑失败，请稍后重试'];
    }

    private function redeemCard(array $post): array
    {
        $cardCode = trim((string) ($post['card_code'] ?? ''));
        if ($cardCode === '') {
            return ['code' => -1, 'msg' => '请输入卡密代码'];
        }
        $result = (new CardService($this->db))->redeemCard($cardCode, $this->uid);
        if (($result['code'] ?? ApiCode::ERROR->value) === ApiCode::OK->value) {
            $result['new_csrf'] = Security::csrfToken();
            $info = (new QuotaService($this->db, $this->conf))->resourceInfo($this->uid);
            if ($info) {
                $result['resource_info'] = $info;
            }
        }
        return $result;
    }

    private function getResource(): array
    {
        $info = (new QuotaService($this->db, $this->conf))->resourceInfo($this->uid);
        if ($info) {
            return ['code' => 0, 'data' => $info];
        }
        return ['code' => -1, 'msg' => '无法获取资源信息'];
    }
}
