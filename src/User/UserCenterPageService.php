<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

use KnotholeDisk\Billing\CardRedemptionRecord;
use KnotholeDisk\Billing\CardRedemptionRepository;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Mail\EmailSender;
use KnotholeDisk\User\Input\UserCenterUpdateInput;

final class UserCenterPageService
{
    public const VIEW_DASHBOARD = 'dashboard';
    public const VIEW_QUOTA = 'quota';
    public const VIEW_PROFILE = 'profile';
    public const VIEW_REDEEM = 'redeem';
    public const VIEW_SECURITY = 'security';
    public const ALLOWED_VIEWS = [
        self::VIEW_DASHBOARD,
        self::VIEW_QUOTA,
        self::VIEW_PROFILE,
        self::VIEW_REDEEM,
        self::VIEW_SECURITY,
    ];

    private const VIEW_META = [
        self::VIEW_QUOTA => ['资源配额', '查看存储空间、流量与使用情况'],
        self::VIEW_PROFILE => ['个人资料', '管理头像、昵称与联系方式'],
        self::VIEW_REDEEM => ['卡密兑换', '兑换存储空间与会员权益'],
        self::VIEW_SECURITY => ['账号安全', '修改密码并管理账号绑定'],
    ];

    private const DEFAULT_AVATAR_SVG = 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="35" r="20" fill="%23ccc"/><circle cx="50" cy="90" r="35" fill="%23ccc"/></svg>';
    private const DEFAULT_AVATAR_PNG = '../assets/img/avatar.png';

    private UserPanelRepository $repo;
    private QuotaService $quota;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $siteUrl,
        private SessionStoreInterface $session
    ) {
        $this->repo = new UserPanelRepository($db);
        $this->quota = new QuotaService($db, $conf);
    }

    public function handlePost(int $uid, UserRecord $user, UserCenterUpdateInput $input): array
    {
        $action = $input->action;
        if ($action === '') {
            return ['code' => -1, 'msg' => '缺少操作参数'];
        }
        $service = new AccountCenterService(
            $this->db,
            $this->conf,
            $uid,
            $user,
            $this->emailEnabled(),
            $this->session
        );
        return $service->handleAction($action, $input);
    }

    public function viewData(int $uid, UserRecord $user, string $view): array
    {
        if (!in_array($view, self::ALLOWED_VIEWS, true)) {
            $view = self::VIEW_DASHBOARD;
        }
        $meta = self::VIEW_META[$view] ?? null;
        $viewTitle = $meta !== null ? $meta[0] : '';
        $viewDescription = $meta !== null ? $meta[1] : '';
        $siteTitle = (string) ($this->conf['title'] ?? '');
        $title = ($view === self::VIEW_DASHBOARD ? '个人中心' : $viewTitle) . ' - ' . $siteTitle;
        $resourceInfo = $this->quota->resourceInfo($uid);
        $announcements = [];
        foreach ($this->repo->announcements() as $announcement) {
            $announcements[] = $announcement->toArray();
        }
        $faceimg = trim($user->faceimg);
        $hasAvatar = false;
        if ($faceimg !== '') {
            $siteUrl = $this->siteUrl;
            $isDefault = $faceimg === './assets/img/avatar.png'
                || $faceimg === 'assets/img/avatar.png'
                || $faceimg === '/assets/img/avatar.png'
                || $faceimg === $siteUrl . 'assets/img/avatar.png'
                || (strpos($faceimg, 'avatar.png') !== false
                    && (strpos($faceimg, 'assets/img/') !== false || strpos($faceimg, 'assets\\img\\') !== false));
            $hasAvatar = !$isDefault;
        }
        $nickname = $user->nickname;
        $displayName = $nickname !== '' ? $nickname : $user->username;
        $redeemHistory = [];
        if ($view === self::VIEW_REDEEM) {
            $redeemHistory = array_map(
                static fn (CardRedemptionRecord $record): array => $record->toArray(),
                (new CardRedemptionRepository($this->db))->recentByUser($uid, 10)
            );
        }
        return [
            'view' => $view,
            'isDashboard' => $view === self::VIEW_DASHBOARD,
            'viewTitle' => $viewTitle,
            'viewDescription' => $viewDescription,
            'title' => $title,
            'resourceInfo' => is_array($resourceInfo) ? $resourceInfo : null,
            'announcements' => $announcements,
            'emailEnabled' => $this->emailEnabled(),
            'user' => $user->toArray(),
            'displayName' => $displayName,
            'isVip' => $user->level === 1,
            'qqBound' => $user->qqOpenid !== '',
            'wxBound' => $user->wxOpenid !== '',
            'emailBound' => $user->email !== '',
            'hasAvatar' => $hasAvatar,
            'avatarUrl' => $hasAvatar ? $faceimg : self::DEFAULT_AVATAR_PNG,
            'defaultAvatarSvg' => self::DEFAULT_AVATAR_SVG,
            'defaultAvatarPng' => self::DEFAULT_AVATAR_PNG,
            'redeemHistory' => $redeemHistory,
        ];
    }

    private function emailEnabled(): bool
    {
        return EmailSender::fromDatabase($this->db)->isReady();
    }
}
