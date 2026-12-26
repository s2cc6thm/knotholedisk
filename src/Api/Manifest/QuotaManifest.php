<?php

declare(strict_types=1);

namespace KnotholeDisk\Api\Manifest;

final class QuotaManifest
{
    public static function actions(): array
    {
        return [
            'quota_info' => [
                'module' => 'quota', 'public' => false, 'method' => 'GET',
                'title' => '获取配额信息',
                'desc' => '获取存储空间与流量配额的已用、总量、剩余和百分比。',
                'params' => [],
                'returns' => [
                    ['storage_used', 'int', '已用存储（字节）'],
                    ['storage_used_formatted', 'string', '格式化已用存储'],
                    ['storage_total', 'int', '存储总量（字节），0 表示无限'],
                    ['storage_total_formatted', 'string', '格式化存储总量'],
                    ['storage_remaining', 'int', '剩余存储（字节）'],
                    ['storage_remaining_formatted', 'string', '格式化剩余存储'],
                    ['storage_percentage', 'number', '已用百分比'],
                    ['traffic_used', 'int', '已用流量（字节）'],
                    ['traffic_used_formatted', 'string', '格式化已用流量'],
                    ['traffic_total', 'int', '流量总量（字节），0 表示无限'],
                    ['traffic_total_formatted', 'string', '格式化流量总量'],
                    ['traffic_remaining', 'int', '剩余流量（字节）'],
                    ['traffic_remaining_formatted', 'string', '格式化剩余流量'],
                    ['traffic_percentage', 'number', '已用百分比'],
                    ['storage_extra', 'int', '额外存储配额（字节）'],
                    ['traffic_extra', 'int', '额外流量配额（字节）'],
                    ['storage_expire', 'string|null', '额外存储配额过期时间'],
                    ['traffic_expire', 'string|null', '额外流量配额过期时间'],
                    ['is_storage_unlimited', 'bool', '存储是否无限制'],
                    ['is_traffic_unlimited', 'bool', '流量是否无限制'],
                ],
            ],
            'stats_summary' => [
                'module' => 'quota', 'public' => false, 'method' => 'GET',
                'title' => '获取综合统计',
                'desc' => '获取配额概览以及文件、文件夹统计。',
                'params' => [],
                'returns' => [
                    ['resource', 'object', '与 quota_info 相同结构'],
                    ['files.total_count', 'int', '有效文件总数'],
                    ['files.today_uploads', 'int', '今日上传数量'],
                    ['files.total_downloads', 'int', '累计下载次数'],
                    ['folders.total_count', 'int', '文件夹总数'],
                ],
            ],
            'disk_usage' => [
                'module' => 'quota', 'public' => false, 'method' => 'GET',
                'title' => '获取磁盘使用详情',
                'desc' => '按扩展名统计有效文件的占用空间。',
                'params' => [],
                'returns' => [
                    ['total_used_bytes', 'int', '已用总字节数'],
                    ['total_used_formatted', 'string', '格式化已用空间'],
                    ['storage_total_bytes', 'int', '存储总量（字节）'],
                    ['storage_percentage', 'number', '已用百分比'],
                    ['is_unlimited', 'bool', '是否不限空间'],
                    ['by_type', 'array', '按类型统计：type、count、total_size、total_size_formatted'],
                ],
            ],
            'traffic_logs' => [
                'module' => 'quota', 'public' => false, 'method' => 'GET',
                'title' => '获取流量日志',
                'desc' => '分页获取当前用户文件产生的流量记录。',
                'params' => [
                    ['days', 'int', '否', '查询最近 N 天，1-90，默认 7'],
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['days', 'int', '查询天数'],
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array', '日志列表，含 file_id、file_name、file_size、file_type、access_type、traffic_size、traffic_size_formatted、visitor_uid、visitor_ip、created_at'],
                ],
            ],
            'redeem' => [
                'module' => 'quota', 'public' => false, 'method' => 'POST',
                'title' => '兑换卡密',
                'desc' => '使用卡密为当前用户增加存储配额、流量配额或等级。',
                'params' => [
                    ['card_code', 'string', '是', '卡密代码'],
                ],
                'returns' => [
                    ['storage_added', 'int', '增加的存储配额（字节）'],
                    ['storage_added_formatted', 'string', '格式化存储增加量'],
                    ['traffic_added', 'int', '增加的流量配额（字节）'],
                    ['traffic_added_formatted', 'string', '格式化流量增加量'],
                    ['level_upgraded', 'bool', '是否升级等级'],
                    ['resource', 'object', '兑换后的配额信息，同 quota_info'],
                ],
            ],
            'redeem_history' => [
                'module' => 'quota', 'public' => false, 'method' => 'GET',
                'title' => '获取卡密兑换记录',
                'desc' => '分页获取当前用户已使用的卡密记录。',
                'params' => [
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array', '记录列表，含 card_code、card_type、storage_quota、traffic_quota、used_time、expire_time'],
                ],
            ],
        ];
    }
}
