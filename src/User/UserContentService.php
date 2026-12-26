<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

use KnotholeDisk\Billing\CardType;
use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Billing\ShopFormatter;
use KnotholeDisk\Billing\ShopHelper;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\User\Input\RecycleActionInput;

final class UserContentService
{
    private UserPanelRepository $repo;
    private QuotaService $quota;
    private QuotaAlertService $alerts;
    private ShopHelper $shop;
    private WalletService $wallet;
    private SessionStoreInterface $session;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private StorageInterface $stor,
        private string $clientIp,
        SessionStoreInterface $session
    ) {
        $this->repo = new UserPanelRepository($db);
        $this->quota = new QuotaService($db, $conf);
        $this->alerts = new QuotaAlertService($db, $conf);
        $this->shop = new ShopHelper($db, $conf);
        $this->wallet = new WalletService($db);
        $this->session = $session;
    }

    public function sharesData(int $uid): array
    {
        $files = [];
        $activeShares = 0;
        $totalDownloads = 0;
        $totalViews = 0;
        foreach ($this->repo->shares($uid) as $record) {
            $directOn = FileSharePolicy::isDirectEnabled($record);
            $normalOn = FileSharePolicy::isNormalEnabled($record);
            $expired = FileSharePolicy::isExpired($record);
            $hasActiveLink = $directOn || $normalOn;
            $rowState = $expired ? 'expired' : ($hasActiveLink ? 'active' : 'off');
            $stateLabel = $expired ? '已失效' : ($hasActiveLink ? '分享中' : '已关闭');
            $item = $record->toRow();
            $item['direct_on'] = $directOn;
            $item['normal_on'] = $normalOn;
            $item['expired'] = $expired;
            $item['row_state'] = $rowState;
            $item['state_label'] = $stateLabel;
            $item['expiry_text'] = $expired
                ? '已失效'
                : ($record->shareExpiresAt !== null ? '有效至 ' . $record->shareExpiresAt : '长期有效');
            $item['searchable_name'] = function_exists('mb_strtolower') ? mb_strtolower($record->name, 'UTF-8') : strtolower($record->name);
            $files[] = $item;
            $activeShares += ($directOn ? 1 : 0) + ($normalOn ? 1 : 0);
            $totalDownloads += $record->count;
            $totalViews += $record->shareCount;
        }
        return [
            'files' => $files,
            'fileCount' => count($files),
            'activeShares' => $activeShares,
            'totalDownloads' => $totalDownloads,
            'totalViews' => $totalViews,
        ];
    }

    public function recycleFiles(int $uid): array
    {
        return $this->repo->recycleFiles($uid);
    }

    public function handleRecyclePost(int $uid, RecycleActionInput $input): string
    {
        $id = $input->id;
        $file = $this->repo->recycleFile($id, $uid);
        if ($file === null) {
            return '文件不存在或已被处理。';
        }
        $action = $input->action;
        $lifecycle = new FileLifecycleService($this->db, $this->stor, $this->conf, $this->clientIp);
        if ($action === 'restore') {
            $user = $this->repo->userRow($uid);
            $userArray = $user !== null ? $user->toArray() : null;
            $quota = $this->quota->evaluateQuota($userArray, false, QuotaResource::STORAGE, $file->size);
            if (!$quota->isAllowed()) {
                return '空间不足，无法恢复该文件。';
            }
            $targetFolderId = $file->folderId;
            if ($targetFolderId > 0 && (new FolderRepository($this->db))->findById($targetFolderId, $uid) === null) {
                $targetFolderId = 0;
            }
            if ($lifecycle->restore($file, $targetFolderId, $uid, 'user')) {
                $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::STORAGE);
                return '文件已恢复。';
            }
            return '';
        }
        if ($action === 'purge') {
            if ($lifecycle->purge($file, $uid, 'user')) {
                return '文件已彻底删除。';
            }
        }
        return '';
    }

    public function shopData(int $uid): array
    {
        $products = [];
        foreach ($this->repo->shopProducts() as $product) {
            $item = $product->toArray();
            $type = $product->productType;
            $item['type_label'] = $type === CardType::STORAGE
                ? '存储扩容'
                : ($type === CardType::TRAFFIC ? '流量加油包' : '组合套餐');
            $products[] = $item;
        }
        $labels = ShopFormatter::paymentLabels();
        $delayMethods = [];
        foreach ($labels as $key => $label) {
            if (!empty($this->shop->setting('delay_' . $key . '_qr'))) {
                $delayMethods[$key] = $label;
            }
        }
        $epayEnabled = $this->shop->setting('epay_enabled') === '1'
            && !empty($this->shop->setting('epay_api'))
            && !empty($this->shop->setting('epay_pid'))
            && !empty($this->shop->setting('epay_key'));
        return [
            'products' => $products,
            'labels' => $labels,
            'delayMethods' => $delayMethods,
            'epayEnabled' => $epayEnabled,
            'walletEnabled' => true,
            'walletBalance' => $this->wallet->balance($uid),
        ];
    }

    public function delayPaymentData(int $uid, string $orderNo): array
    {
        $order = $this->repo->orderByNoForUser($orderNo, $uid);
        if ($order === null || $order->paymentType !== PaymentType::DELAY) {
            return [
                'ok' => false,
                'error' => [
                    'code' => 404,
                    'badge' => '404',
                    'tone' => 'warning',
                    'icon' => 'fa-file-text-o',
                    'title' => '订单不存在或无权访问',
                    'message' => '未找到对应的人工支付订单，请返回商城查看订单记录。',
                    'actions' => [
                        ['label' => '返回商城', 'href' => 'shop.php', 'icon' => 'fa-shopping-bag', 'variant' => 'primary'],
                        ['label' => '返回首页', 'href' => '../', 'icon' => 'fa-home', 'variant' => 'secondary'],
                    ],
                ],
            ];
        }
        $methodLabels = ShopFormatter::paymentLabels();
        $method = $order->paymentMethod;
        $qr = (string) $this->shop->setting('delay_' . $method . '_qr');
        if ($qr === '') {
            return [
                'ok' => false,
                'error' => [
                    'code' => 400,
                    'badge' => '支付受限',
                    'tone' => 'warning',
                    'icon' => 'fa-credit-card',
                    'title' => '该支付方式已关闭',
                    'message' => '管理员已关闭当前支付渠道，请返回商城重新选择其他方式。',
                    'actions' => [
                        ['label' => '返回商城', 'href' => 'shop.php', 'icon' => 'fa-shopping-bag', 'variant' => 'primary'],
                        ['label' => '返回首页', 'href' => '../', 'icon' => 'fa-home', 'variant' => 'secondary'],
                    ],
                ],
            ];
        }
        $orderNoValue = $order->orderNo;
        $rawCaptchas = $this->session->get('delay_captcha', []);
        $captchas = is_array($rawCaptchas) ? $rawCaptchas : [];
        $captcha = $captchas[$orderNoValue] ?? null;
        if (!is_array($captcha) || intval($captcha['expire'] ?? 0) < time()) {
            $left = random_int(3, 9);
            $right = random_int(2, 9);
            $captcha = ['left' => $left, 'right' => $right, 'answer' => $left + $right, 'expire' => time() + 600, 'fails' => 0];
            $captchas[$orderNoValue] = $captcha;
            $this->session->set('delay_captcha', $captchas);
        }
        $user = $this->repo->userRow($uid);
        return [
            'ok' => true,
            'data' => [
                'title' => '人工支付 - ' . (string) ($this->conf['title'] ?? ''),
                'order' => $order->toArray(),
                'methodLabel' => $methodLabels[$method] ?? '指定方式',
                'qrPath' => $qr,
                'captcha' => $captcha,
                'username' => $user !== null ? $user->username : '',
                'pendingReview' => $order->status === OrderStatus::PENDING_REVIEW,
                'canSubmit' => $order->status === OrderStatus::PENDING_PAYMENT,
            ],
        ];
    }
}
