<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use Throwable;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
use RainbowDrive\Core\Settings;
use RainbowDrive\Database\ConnectionInterface;

final class OrderCleanupService
{
    private const LIMIT_PER_CATEGORY = 200;

    private const CATEGORIES = [
        'file' => [
            'label' => '付费文件订单',
            'table' => 'pre_file_payment_order',
            'days_key' => 'order_cleanup_file_days',
            'uid_sql' => 'COALESCE(o.buyer_uid, o.owner_uid, 0)',
            'eligible_statuses' => ['cancelled', 'rejected'],
        ],
        'shop' => [
            'label' => '商城/套餐订单',
            'table' => 'pre_shop_order',
            'days_key' => 'order_cleanup_shop_days',
            'uid_sql' => 'o.uid',
            'eligible_statuses' => ['cancelled', 'rejected'],
        ],
        'withdrawal' => [
            'label' => '提现审核',
            'table' => 'pre_withdrawal',
            'days_key' => 'order_cleanup_withdraw_days',
            'uid_sql' => 'o.uid',
            'eligible_statuses' => [],
        ],
    ];

    public function __construct(private ConnectionInterface $db)
    {
    }

    public function settings(): array
    {
        $settings = new Settings($this->db);
        $result = [];
        foreach (self::CATEGORIES as $key => $category) {
            $value = $settings->get($category['days_key'], '0');
            $result[$key] = is_scalar($value) && preg_match('/^(0|[1-9][0-9]*)$/', (string) $value) === 1
                ? (int) $value
                : 0;
        }
        return $result;
    }

    public function saveSettings(array $values): void
    {
        $validated = [];
        foreach (self::CATEGORIES as $key => $category) {
            $value = $values[$key] ?? null;
            if (!is_string($value) || preg_match('/^(0|[1-9][0-9]*)$/', $value) !== 1 || filter_var($value, FILTER_VALIDATE_INT) === false) {
                throw new BusinessException(self::categoryLabel($category) . '保留天数必须填写 0 或正整数。');
            }
            $validated[$category['days_key']] = (string) (int) $value;
        }
        $settings = new Settings($this->db);
        if (!$this->db->beginTransaction()) {
            throw new BusinessException('无法开启配置保存事务。');
        }
        try {
            foreach ($validated as $key => $value) {
                if (!$settings->set($key, $value)) {
                    throw new BusinessException('保存订单清理配置失败，请检查数据库状态后重试。');
                }
            }
            if (!$this->db->commit()) {
                throw new BusinessException('订单清理配置提交失败。');
            }
        } catch (Throwable $e) {
            try {
                $this->db->rollBack();
            } catch (Throwable) {
            }
            if ($e instanceof BusinessException) {
                throw $e;
            }
            Logger::error('Order cleanup settings save failed: ' . $e->getMessage());
            throw new BusinessException('保存订单清理配置失败，请稍后重试。');
        }
    }

    public function overview(): array
    {
        $settings = $this->settings();
        $counts = [];
        foreach (self::CATEGORIES as $key => $category) {
            $days = $settings[$key];
            $counts[$key] = $days === 0 ? 0 : $this->dueCount($key, $category, $days);
        }
        $rows = $this->db->getAll(
            'SELECT category,order_id,order_uid,order_status,order_summary,reminded_at,cleaned_at,retention_reason FROM pre_order_cleanup_log ORDER BY reminded_at DESC,id DESC LIMIT 20'
        );
        return ['due' => $counts, 'recent' => is_array($rows) ? $rows : []];
    }

    public function run(): array
    {
        $counts = ['reminded' => 0, 'deleted' => 0, 'retained' => 0, 'failed' => 0];
        foreach (self::CATEGORIES as $categoryKey => $category) {
            $days = $this->settings()[$categoryKey];
            if ($days === 0) {
                continue;
            }
            try {
                $cutoff = date('Y-m-d H:i:s', time() - ($days * 86400));
                $retryStatuses = $category['eligible_statuses'] === []
                    ? ''
                    : ' OR (o.status IN (' . implode(',', array_map(static fn (string $status): string => "'" . $status . "'", $category['eligible_statuses'])) . ') AND EXISTS (SELECT 1 FROM pre_order_cleanup_log r WHERE r.category=:retry_category AND r.order_id=o.id AND r.cleaned_at IS NULL AND r.retention_reason LIKE \'当前状态为 %\'))';
                $queryParams = [':cutoff' => $cutoff, ':category' => $categoryKey];
                if ($retryStatuses !== '') {
                    $queryParams[':retry_category'] = $categoryKey;
                }
                $rows = $this->db->getAll(
                    'SELECT o.*,' . $category['uid_sql'] . ' AS order_uid FROM ' . $category['table'] . ' o WHERE o.created_at<=:cutoff AND (NOT EXISTS (SELECT 1 FROM pre_order_cleanup_log l WHERE l.category=:category AND l.order_id=o.id)' . $retryStatuses . ') ORDER BY o.created_at ASC,o.id ASC LIMIT ' . self::LIMIT_PER_CATEGORY,
                    $queryParams
                );
                foreach (is_array($rows) ? $rows : [] as $row) {
                    try {
                        $result = $this->processOrder($categoryKey, $category, $row);
                        if ($result === null) {
                            continue;
                        }
                        if ($result['reminded']) {
                            $counts['reminded']++;
                        }
                        if ($result['deleted']) {
                            $counts['deleted']++;
                        } elseif ($result['reminded']) {
                            $counts['retained']++;
                        }
                    } catch (Throwable $e) {
                        $counts['failed']++;
                        Logger::error('Order cleanup failed for ' . $categoryKey . ' #' . (int) ($row['id'] ?? 0) . ': ' . $e->getMessage());
                    }
                }
            } catch (Throwable $e) {
                $counts['failed']++;
                Logger::error('Order cleanup scan failed for ' . $categoryKey . ': ' . $e->getMessage());
            }
        }
        return $counts;
    }

    private function processOrder(string $categoryKey, array $category, array $row): ?array
    {
        $id = (int) ($row['id'] ?? 0);
        if ($id < 1 || !$this->db->beginTransaction()) {
            throw new BusinessException('无法开启订单清理事务。');
        }
        try {
            $locked = $this->db->getRow('SELECT id,status FROM ' . $category['table'] . ' WHERE id=:id FOR UPDATE', [':id' => $id]);
            if (!is_array($locked)) {
                $this->db->rollBack();
                return null;
            }
            $reason = $this->retentionReason($categoryKey, $id, (string) ($locked['status'] ?? ''));
            $canDelete = $reason === '';
            $existing = $this->db->getRow('SELECT cleaned_at,retention_reason FROM pre_order_cleanup_log WHERE category=:category AND order_id=:id FOR UPDATE', [':category' => $categoryKey, ':id' => $id]);
            if (is_array($existing) && !empty($existing['cleaned_at'])) {
                $this->db->rollBack();
                return null;
            }
            $retryingStatusRetention = is_array($existing)
                && str_starts_with((string) ($existing['retention_reason'] ?? ''), '当前状态为 ')
                && $canDelete;
            $reminded = false;
            if (!is_array($existing)) {
                $inserted = $this->db->execAffected(
                    'INSERT IGNORE INTO pre_order_cleanup_log (category,order_id,order_uid,order_status,order_summary,reminded_at,cleaned_at,retention_reason) VALUES (:category,:order_id,:uid,:status,:summary,NOW(),NULL,:reason)',
                    [
                        ':category' => $categoryKey,
                        ':order_id' => $id,
                        ':uid' => (int) ($row['order_uid'] ?? 0),
                        ':status' => (string) ($locked['status'] ?? ''),
                        ':summary' => mb_substr($this->summary($categoryKey, $row), 0, 500, 'UTF-8'),
                        ':reason' => $canDelete ? null : mb_substr($reason, 0, 500, 'UTF-8'),
                    ]
                );
                if ($inserted === false) {
                    throw new BusinessException('到期提醒日志写入失败。');
                }
                if ($inserted < 1) {
                    $this->db->rollBack();
                    return null;
                }
                $reminded = true;
            } elseif (!$retryingStatusRetention) {
                $this->db->rollBack();
                return null;
            }
            if ($canDelete) {
                $deleted = $this->db->execAffected('DELETE FROM ' . $category['table'] . ' WHERE id=:id AND status=:status', [':id' => $id, ':status' => (string) $locked['status']]);
                if ($deleted !== 1) {
                    throw new BusinessException('订单状态已变更，清理未执行。');
                }
                if ($this->db->exec('UPDATE pre_order_cleanup_log SET cleaned_at=NOW(),retention_reason=NULL WHERE category=:category AND order_id=:id', [':category' => $categoryKey, ':id' => $id]) === false) {
                    throw new BusinessException('订单清理结果写入失败。');
                }
            }
            if (!$this->db->commit()) {
                throw new BusinessException('订单清理事务提交失败。');
            }
            return ['reminded' => $reminded, 'deleted' => $canDelete];
        } catch (Throwable $e) {
            try {
                $this->db->rollBack();
            } catch (Throwable) {
            }
            throw $e;
        }
    }

    private function retentionReason(string $categoryKey, int $id, string $status): string
    {
        if ($categoryKey === 'withdrawal') {
            return '提现记录涉及钱包余额及审核账本，保留原始记录。';
        }
        $allowed = self::CATEGORIES[$categoryKey]['eligible_statuses'];
        if (!in_array($status, $allowed, true)) {
            return '当前状态为 ' . $status . '，可能仍涉及支付、审核、权益或配额，保留原始记录。';
        }
        $referenceType = $categoryKey === 'file' ? 'file_order' : 'shop_order';
        if ($categoryKey === 'file') {
            $entitlements = (int) $this->db->getColumn('SELECT COUNT(*) FROM pre_file_entitlement WHERE order_id=:id', [':id' => $id]);
            if ($entitlements > 0) {
                return '订单存在文件购买权益，保留原始记录。';
            }
        }
        $ledger = (int) $this->db->getColumn('SELECT COUNT(*) FROM pre_wallet_ledger WHERE reference_type=:type AND reference_id=:id', [':type' => $referenceType, ':id' => $id]);
        if ($ledger > 0) {
            return '订单存在钱包流水，保留原始记录。';
        }
        $entityType = $categoryKey === 'file' ? 'file_payment_order' : 'shop_order';
        $events = (int) $this->db->getColumn('SELECT COUNT(*) FROM pre_business_event WHERE entity_type=:type AND entity_id=:id', [':type' => $entityType, ':id' => $id]);
        if ($events > 0) {
            return '订单存在业务事件账本记录，保留原始记录。';
        }
        return '';
    }

    private function dueCount(string $categoryKey, array $category, int $days): int
    {
        $cutoff = date('Y-m-d H:i:s', time() - ($days * 86400));
        return (int) $this->db->getColumn(
            'SELECT COUNT(*) FROM ' . $category['table'] . ' o WHERE o.created_at<=:cutoff AND NOT EXISTS (SELECT 1 FROM pre_order_cleanup_log l WHERE l.category=:category AND l.order_id=o.id)',
            [':cutoff' => $cutoff, ':category' => $categoryKey]
        );
    }

    private static function categoryLabel(array $category): string
    {
        return (string) $category['label'];
    }

    private function summary(string $categoryKey, array $row): string
    {
        if ($categoryKey === 'file') {
            return '订单 ' . (string) ($row['order_no'] ?? '') . '，文件 #' . (int) ($row['file_id'] ?? 0) . '，金额 ' . (string) ($row['amount'] ?? '0');
        }
        if ($categoryKey === 'shop') {
            return '订单 ' . (string) ($row['order_no'] ?? '') . '，' . (string) ($row['product_title'] ?? '') . '，金额 ' . (string) ($row['amount'] ?? '0');
        }
        return '提现申请 #' . (int) ($row['id'] ?? 0) . '，金额 ' . (string) ($row['amount'] ?? '0');
    }
}
