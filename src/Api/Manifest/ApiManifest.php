<?php

declare(strict_types=1);

namespace KnotholeDisk\Api\Manifest;

final class ApiManifest
{
    public static function all(): array
    {
        return [
            'version' => '1.0',
            'modules' => self::modules(),
            'objects' => self::objects(),
            'actions' => array_merge(
                SystemManifest::actions(),
                FileManifest::actions(),
                UploadManifest::actions(),
                FileManifest::recycleActions(),
                FolderShareManifest::actions(),
                QuotaManifest::actions(),
                ShopManifest::actions(),
                MessageManifest::actions()
            ),
        ];
    }

    public static function modules(): array
    {
        return [
            'account' => ['title' => '账号与认证', 'desc' => '登录、注册、个人资料、密码与系统能力查询。'],
            'files' => ['title' => '文件与上传', 'desc' => '文件查询、管理、上传、回收站与文件属性。'],
            'folders' => ['title' => '文件夹管理', 'desc' => '文件夹的创建、重命名、移动、排序、删除与分享设置。'],
            'shares' => ['title' => '分享与转存', 'desc' => '文件分享开关、分享列表以及通过链接转存文件或文件夹。'],
            'quota' => ['title' => '配额、统计与卡密', 'desc' => '存储与流量配额、使用统计、流量日志、卡密兑换。'],
            'shop' => ['title' => '商城、订单与钱包', 'desc' => '配额商品、订单支付、付费文件解锁、钱包余额、流水与提现。'],
            'messages' => ['title' => '消息与公告', 'desc' => '站内信、与管理员对话以及公告查询。'],
        ];
    }

    public static function objects(): array
    {
        return [
            'file' => [
                'desc' => '文件对象。',
                'fields' => [
                    ['id', 'int', '文件 ID'],
                    ['file_id', 'int', '文件 ID（与 id 相同）'],
                    ['name', 'string', '文件名'],
                    ['type', 'string', '扩展名（小写）'],
                    ['size', 'int', '文件大小（字节）'],
                    ['size_formatted', 'string', '格式化大小'],
                    ['hash', 'string', '文件 MD5'],
                    ['folder_id', 'int', '所在文件夹 ID，0 为根目录'],
                    ['hide', 'int', '1 表示不在首页展示'],
                    ['block', 'int', '审核状态：0 正常，1 已屏蔽，2 待审核'],
                    ['addtime', 'string', '上传时间'],
                    ['download_count', 'int', '下载次数'],
                    ['has_password', 'bool', '是否设置访问密码'],
                    ['description', 'string', '文件说明'],
                    ['pay_enabled', 'int', '是否开启付费查看：0 否，1 是'],
                    ['pay_price', 'number', '付费金额'],
                    ['share_type', 'int', '分享类型：0 直链，1 普通分享'],
                    ['share_key', 'string|null', '普通分享密钥'],
                    ['share_notice', 'string', '分享页公告'],
                    ['direct_share_enabled', 'int', '直链是否开启：0 否，1 是'],
                    ['normal_share_enabled', 'int', '普通分享是否开启：0 否，1 是'],
                    ['share_expires_at', 'string|null', '分享失效时间'],
                    ['share_expired', 'bool', '分享是否已过期'],
                    ['share_count', 'int', '分享页访问次数'],
                    ['share_link', 'string|null', '普通分享链接'],
                    ['direct_link', 'string|null', '开启直链后的文件直链页面'],
                    ['download_url', 'string', '下载地址'],
                    ['view_url', 'string|null', '在线预览地址'],
                ],
            ],
            'folder' => [
                'desc' => '文件夹对象。',
                'fields' => [
                    ['folder_id', 'int', '文件夹 ID（与 id 相同）'],
                    ['parent_id', 'int', '父文件夹 ID，0 为根目录'],
                    ['name', 'string', '文件夹名称'],
                    ['sort', 'int', '排序值（1-999）'],
                    ['created_at', 'string', '创建时间'],
                    ['updated_at', 'string', '更新时间'],
                    ['share_key', 'string|null', '分享密钥'],
                    ['share_need_pwd', 'int', '分享是否需要访问密码：0 否，1 是'],
                    ['share_pwd', 'string', '分享访问密码（仅分享相关接口返回）'],
                    ['share_notice', 'string', '分享页公告'],
                    ['share_link', 'string|null', '文件夹分享链接'],
                ],
            ],
            'order' => [
                'desc' => '配额商城订单对象。',
                'fields' => [
                    ['order_no', 'string', '订单号'],
                    ['product_id', 'int', '商品 ID'],
                    ['product_title', 'string', '商品标题'],
                    ['product_type', 'string', '商品类型：storage、traffic 或组合类型'],
                    ['storage_quota', 'int', '增加存储配额（字节）'],
                    ['traffic_quota', 'int', '增加流量配额（字节）'],
                    ['amount', 'number', '订单金额'],
                    ['payment_type', 'string', '支付类型：wallet、epay、delay'],
                    ['payment_method', 'string', '支付渠道：alipay、wxpay、qqpay，钱包支付为空'],
                    ['payment', 'string', '组合支付标识，例如 epay_alipay、delay_wxpay、wallet'],
                    ['status', 'string', 'pending_payment、pending_review、paid、rejected、cancelled'],
                    ['status_label', 'string', '状态中文名'],
                    ['reject_reason', 'string', '驳回原因，仅 rejected 时返回'],
                    ['pay_url', 'string|null', '支付跳转链接；易支付为第三方收银台，人工审核为站内页'],
                    ['qr_url', 'string|null', '人工审核收款二维码地址'],
                    ['amount_text', 'string', '展示金额'],
                    ['pay_remark', 'string', '人工审核付款备注（填写用户名）'],
                    ['client_action', 'string', '客户端动作建议：open_pay_url、pay_then_submit_paid、wait_review'],
                    ['submit_endpoint', 'string', '人工审核时用于提交付款的接口 action'],
                    ['instructions', 'string', '人工审核付款说明'],
                    ['created_at', 'string', '创建时间'],
                    ['paid_at', 'string|null', '完成时间'],
                    ['reviewed_at', 'string|null', '审核时间'],
                ],
            ],
            'file_order' => [
                'desc' => '付费文件订单对象。',
                'fields' => [
                    ['order_no', 'string', '订单号'],
                    ['file_id', 'int', '付费文件 ID'],
                    ['amount', 'number', '支付金额'],
                    ['payment_type', 'string', '支付类型：wallet、epay、delay'],
                    ['payment_method', 'string', '支付渠道'],
                    ['payment', 'string', '组合支付标识'],
                    ['status', 'string', 'pending_payment、pending_review、paid、rejected、cancelled'],
                    ['status_label', 'string', '状态中文名'],
                    ['reject_reason', 'string', '驳回原因'],
                    ['pay_url', 'string|null', '支付跳转链接'],
                    ['qr_url', 'string|null', '人工审核收款二维码地址'],
                    ['pay_remark', 'string', '人工审核付款备注'],
                    ['client_action', 'string', '客户端动作建议'],
                    ['submit_endpoint', 'string', '提交付款的接口 action'],
                    ['instructions', 'string', '人工审核付款说明'],
                    ['created_at', 'string', '创建时间'],
                    ['paid_at', 'string|null', '完成时间'],
                ],
            ],
            'withdrawal' => [
                'desc' => '钱包提现申请对象。',
                'fields' => [
                    ['id', 'int', '提现申请 ID'],
                    ['amount', 'number', '提现金额'],
                    ['status', 'string', 'pending_review、paid、rejected'],
                    ['reject_reason', 'string', '驳回原因'],
                    ['created_at', 'string', '申请时间'],
                    ['reviewed_at', 'string|null', '审核时间'],
                ],
            ],
            'message' => [
                'desc' => '站内信消息对象。',
                'fields' => [
                    ['id', 'int', '消息 ID'],
                    ['role', 'string', '发送方：user、admin 或 system'],
                    ['title', 'string', '标题'],
                    ['content', 'string', '正文'],
                    ['reply_to', 'int|null', '回复的根消息 ID'],
                    ['is_read', 'int', '是否已读：0 否，1 是'],
                    ['created_at', 'string', '发送时间'],
                ],
            ],
        ];
    }
}
