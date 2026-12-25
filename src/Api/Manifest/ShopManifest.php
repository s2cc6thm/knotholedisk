<?php

declare(strict_types=1);

namespace RainbowDrive\Api\Manifest;

final class ShopManifest
{
    public static function actions(): array
    {
        return [
            'shop_products' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '获取商城商品与支付方式',
                'desc' => '返回上架商品列表以及当前可用的支付方式。',
                'params' => [],
                'returns' => [
                    ['payment_methods', 'array', '支付方式，每项含 code、type、method、label'],
                    ['products', 'array', '商品列表，每项含 id、title、description、product_type、storage_quota、traffic_quota、price'],
                ],
            ],
            'shop_order_create' => [
                'module' => 'shop', 'public' => false, 'method' => 'POST',
                'title' => '创建商城订单',
                'desc' => '创建配额商城订单。钱包支付立即完成；易支付返回 pay_url；人工审核返回收款二维码与提交审核接口。',
                'params' => [
                    ['product_id', 'int', '是', '商品 ID'],
                    ['payment', 'string', '是', '支付方式 code：wallet、epay_alipay、epay_wxpay、epay_qqpay、delay_alipay、delay_wxpay、delay_qqpay'],
                ],
                'returns' => [
                    ['order', 'Order', '订单对象'],
                    ['paid', 'bool', '是否已支付完成'],
                ],
            ],
            'shop_order_list' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '获取商城订单列表',
                'desc' => '分页获取当前用户的商城订单。',
                'params' => [
                    ['status', 'string', '否', '订单状态筛选'],
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array<Order>', '订单列表'],
                ],
            ],
            'shop_order_detail' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '查询商城订单状态',
                'desc' => '查询单个订单状态；待支付订单会重新生成支付跳转信息，用于客户端轮询。',
                'params' => [
                    ['order_no', 'string', '是', '订单号'],
                ],
                'returns' => [
                    ['order', 'Order', '订单对象'],
                ],
            ],
            'shop_order_submit_paid' => [
                'module' => 'shop', 'public' => false, 'method' => 'POST',
                'title' => '提交人工审核付款',
                'desc' => '用户完成人工转账后提交审核，订单状态变为 pending_review 并通知管理员。',
                'params' => [
                    ['order_no', 'string', '是', '人工审核订单号'],
                ],
                'returns' => [
                    ['order', 'Order', '更新后的订单对象'],
                ],
            ],
            'shop_order_cancel' => [
                'module' => 'shop', 'public' => false, 'method' => 'POST',
                'title' => '取消商城订单',
                'desc' => '取消待支付订单。已提交审核或已支付订单不可取消。',
                'params' => [
                    ['order_no', 'string', '是', '订单号'],
                ],
                'returns' => [
                    ['order', 'Order', '更新后的订单对象'],
                ],
            ],
            'file_order_create' => [
                'module' => 'shop', 'public' => false, 'method' => 'POST',
                'title' => '创建付费文件订单',
                'desc' => '为需要付费查看的文件创建解锁订单。已拥有权益时返回 already_entitled=true。',
                'params' => [
                    ['file_id', 'int', '否', '文件 ID，与 hash 二选一'],
                    ['hash', 'string', '否', '文件 MD5'],
                    ['payment', 'string', '是', '支付方式 code，同 shop_order_create'],
                ],
                'returns' => [
                    ['order', 'FileOrder', '付费文件订单对象；已拥有权益时仅包含 file_id'],
                    ['already_entitled', 'bool', '是否已拥有访问权益'],
                    ['paid', 'bool', '是否已支付成功'],
                ],
            ],
            'file_order_detail' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '查询付费文件订单',
                'desc' => '查询当前用户的付费文件订单详情与状态。',
                'params' => [
                    ['order_no', 'string', '是', '订单号'],
                ],
                'returns' => [
                    ['order', 'FileOrder', '付费文件订单对象'],
                ],
            ],
            'file_order_list' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '获取付费文件订单列表',
                'desc' => '分页获取当前用户作为买家的付费文件订单。',
                'params' => [
                    ['status', 'string', '否', '订单状态筛选'],
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array<FileOrder>', '订单列表'],
                ],
            ],
            'file_order_submit_paid' => [
                'module' => 'shop', 'public' => false, 'method' => 'POST',
                'title' => '提交付费文件人工审核付款',
                'desc' => '付费文件人工付款后提交审核，订单进入 pending_review 并通知管理员。',
                'params' => [
                    ['order_no', 'string', '是', '人工审核订单号'],
                ],
                'returns' => [
                    ['order', 'FileOrder', '更新后的订单对象'],
                ],
            ],
            'wallet_info' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '获取钱包余额',
                'desc' => '获取当前用户钱包可用余额。',
                'params' => [],
                'returns' => [
                    ['balance', 'number', '可用余额'],
                    ['updated_at', 'string|null', '最近更新时间'],
                ],
            ],
            'wallet_ledger' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '获取钱包流水',
                'desc' => '分页获取当前用户钱包收支流水。',
                'params' => [
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array', '流水列表：id、direction、transaction_type、amount、balance_after、counterparty_uid、reference_type、reference_id、remark、created_at'],
                ],
            ],
            'wallet_withdraw' => [
                'module' => 'shop', 'public' => false, 'method' => 'POST',
                'title' => '申请提现',
                'desc' => 'multipart/form-data 提交提现金额与收款二维码图片，提交后进入人工审核并冻结对应余额。',
                'params' => [
                    ['amount', 'number', '是', '提现金额'],
                    ['qr', 'file', '是', '收款二维码图片，PNG/JPG/WEBP，最大 2MB'],
                ],
                'returns' => [
                    ['withdrawal', 'Withdrawal', '提现申请对象'],
                ],
            ],
            'wallet_withdrawals' => [
                'module' => 'shop', 'public' => false, 'method' => 'GET',
                'title' => '获取提现记录',
                'desc' => '分页获取当前用户的提现申请记录。',
                'params' => [
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array<Withdrawal>', '提现申请列表'],
                ],
            ],
        ];
    }
}
