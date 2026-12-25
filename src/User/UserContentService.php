<?php

declare(strict_types=1);

/* 用户中心内容面板服务：分享概览、回收站操作、配额商城视图与人工支付验证码准备。 */

namespace RainbowDrive\User;

use RainbowDrive\Billing\CardType;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Core\App;
use RainbowDrive\Core\AuditLogger;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\BlobStorageService;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\User\Input\RecycleActionInput;

final class UserContentService
{
    private UserPanelRepository $repo;
    private QuotaService $quota;
    private QuotaAlertService $alerts;
    private AuditLogger $audit;
    private BlobStorageService $blobs;
    private ShopHelper $shop;
    private WalletService $wallet;
    private SessionStoreInterface $session;

    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        ConnectionInterface $db,
        private array $conf,
        StorageInterface $stor,
        string $clientIp,
        ?SessionStoreInterface $session = null
    ) {
        $this->repo = new UserPanelRepository($db);
        $this->quota = new QuotaService($db, $conf);
        $this->alerts = new QuotaAlertService($db, $conf);
        $this->audit = new AuditLogger($db, $clientIp);
        $this->blobs = new BlobStorageService($db, $stor);
        $this->shop = new ShopHelper($db, $conf);
        $this->wallet = new WalletService($db);
        $this->session = $session ?? App::session();
    }

    /**
     * @return array<string, mixed>
     */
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
        if (!Http::checkRefererHost()) {
            return '请求来源无效，请刷新页面后重试。';
        }
        if (!Security::csrfVerify($input->csrfToken)) {
            return '请求已过期，请刷新后重试。';
        }
        $id = $input->id;
        $file = $this->repo->recycleFile($id, $uid);
        if ($file === null) {
            return '文件不存在或已被处理。';
        }
        $action = $input->action;
        $fileSize = $file->size;
        $fileHash = $file->hash;
        if ($action === 'restore') {
            $user = $this->repo->userRow($uid);
            $userArray = $user !== null ? $user->toArray() : null;
            $quota = $this->quota->evaluateQuota($userArray, false, QuotaResource::STORAGE, $fileSize);
            if (!$quota->isAllowed()) {
                return '空间不足，无法恢复该文件。';
            }
            if ($this->repo->restoreRecycleFile($id, $uid)) {
                $this->repo->incrementStorageUsed($uid, $fileSize);
                $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::STORAGE);
                $this->audit->logEvent('file', $id, 'file.restored', ['hash' => $fileHash, 'size' => $fileSize], 'user', $uid);
                return '文件已恢复。';
            }
            return '';
        }
        if ($action === 'purge') {
            if ($this->repo->purgeRecycleFile($id, $uid)) {
                $this->blobs->deleteIfUnreferenced($fileHash);
                $this->audit->logEvent('file', $id, 'file.purged', ['hash' => $fileHash, 'size' => $fileSize], 'user', $uid);
                return '文件已彻底删除。';
            }
        }
        return '';
    }

    /**
     * @return array<string, mixed>
     */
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

    /**
     * @return array<string, mixed>
     */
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
