<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use InvalidArgumentException;
use KnotholeDisk\Core\BusinessException;

final class OrderCleanupSettings
{
    public const CATEGORY_FILE = 'file';
    public const CATEGORY_SHOP = 'shop';
    public const CATEGORY_WITHDRAWAL = 'withdrawal';

    private const CATEGORY_LABELS = [
        self::CATEGORY_FILE => '付费文件订单',
        self::CATEGORY_SHOP => '商城/套餐订单',
        self::CATEGORY_WITHDRAWAL => '提现审核',
    ];

    private const CONFIG_KEYS = [
        self::CATEGORY_FILE => 'order_cleanup_file_days',
        self::CATEGORY_SHOP => 'order_cleanup_shop_days',
        self::CATEGORY_WITHDRAWAL => 'order_cleanup_withdraw_days',
    ];

    public function __construct(
        public readonly int $fileDays,
        public readonly int $shopDays,
        public readonly int $withdrawDays
    ) {
        if ($fileDays < 0 || $shopDays < 0 || $withdrawDays < 0) {
            throw new BusinessException('保留天数必须填写 0 或正整数。');
        }
    }

    public static function fromInput(mixed $file, mixed $shop, mixed $withdraw): self
    {
        return new self(
            self::parseInputDays($file, self::CATEGORY_FILE),
            self::parseInputDays($shop, self::CATEGORY_SHOP),
            self::parseInputDays($withdraw, self::CATEGORY_WITHDRAWAL)
        );
    }

    public static function fromStored(mixed $file, mixed $shop, mixed $withdraw): self
    {
        return new self(
            self::parseStoredDays($file),
            self::parseStoredDays($shop),
            self::parseStoredDays($withdraw)
        );
    }

    public function daysFor(string $category): int
    {
        return match ($category) {
            self::CATEGORY_FILE => $this->fileDays,
            self::CATEGORY_SHOP => $this->shopDays,
            self::CATEGORY_WITHDRAWAL => $this->withdrawDays,
            default => throw new InvalidArgumentException('未知的订单清理类别：' . $category),
        };
    }

    public function toConfigMap(): array
    {
        return [
            self::CONFIG_KEYS[self::CATEGORY_FILE] => (string) $this->fileDays,
            self::CONFIG_KEYS[self::CATEGORY_SHOP] => (string) $this->shopDays,
            self::CONFIG_KEYS[self::CATEGORY_WITHDRAWAL] => (string) $this->withdrawDays,
        ];
    }

    public static function configKey(string $category): string
    {
        if (!isset(self::CONFIG_KEYS[$category])) {
            throw new InvalidArgumentException('未知的订单清理类别：' . $category);
        }
        return self::CONFIG_KEYS[$category];
    }

    private static function parseInputDays(mixed $value, string $category): int
    {
        if (!is_string($value) || preg_match('/^(0|[1-9][0-9]*)$/', $value) !== 1 || filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new BusinessException(self::CATEGORY_LABELS[$category] . '保留天数必须填写 0 或正整数。');
        }
        return (int) $value;
    }

    private static function parseStoredDays(mixed $value): int
    {
        if (!is_scalar($value) || preg_match('/^(0|[1-9][0-9]*)$/', (string) $value) !== 1) {
            return 0;
        }
        return (int) $value;
    }
}
