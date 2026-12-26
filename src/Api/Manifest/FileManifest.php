<?php

declare(strict_types=1);

namespace KnotholeDisk\Api\Manifest;

final class FileManifest
{
    public static function actions(): array
    {
        return [
            'file_list' => [
                'module' => 'files', 'public' => false, 'method' => 'GET',
                'title' => '获取文件列表',
                'desc' => '按文件夹列出文件；提供 kw 时在当前用户全部文件中搜索。',
                'params' => [
                    ['folder_id', 'int', '否', '文件夹 ID，默认 0（根目录）'],
                    ['kw', 'string', '否', '文件名关键词'],
                    ['type', 'string', '否', '扩展名筛选，多个用逗号分隔'],
                    ['sort', 'string', '否', '排序字段：id、name、size、addtime、downloads'],
                    ['order', 'string', '否', 'ASC 或 DESC，默认 DESC'],
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['folder_id', 'int', '查询的文件夹 ID'],
                    ['keyword', 'string', '搜索关键词'],
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array<File>', '文件对象列表'],
                ],
            ],
            'file_info' => [
                'module' => 'files', 'public' => false, 'method' => 'GET',
                'title' => '获取文件详情',
                'desc' => '通过 file_id 或 hash 获取当前用户的文件详情。',
                'params' => [
                    ['file_id', 'int', '否', '文件 ID，与 hash 二选一'],
                    ['hash', 'string', '否', '文件 MD5'],
                ],
                'returns' => [
                    ['file', 'File', '文件对象'],
                ],
            ],
            'file_rename' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '重命名文件',
                'desc' => '修改文件名；未提供扩展名时自动补全原扩展名。同目录重名将被拒绝。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                    ['new_name', 'string', '是', '新文件名'],
                ],
                'returns' => [
                    ['file', 'File', '更新后的文件对象'],
                ],
            ],
            'file_delete' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '删除文件',
                'desc' => '将文件移入回收站，30 天后可清理。已冻结（block=1）文件不可删除。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['lifecycle_status', 'string', '固定为 deleted'],
                ],
            ],
            'file_batch_delete' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '批量删除文件或文件夹',
                'desc' => '批量将文件移入回收站；文件夹会递归处理，其中的文件同样进入回收站。',
                'params' => [
                    ['file_ids', 'array<int>', '否', '文件 ID 列表'],
                    ['folder_ids', 'array<int>', '否', '文件夹 ID 列表'],
                ],
                'returns' => [
                    ['deleted_files', 'int', '成功移入回收站的文件数'],
                    ['deleted_folders', 'int', '成功删除的文件夹数'],
                    ['failed', 'int', '失败数量'],
                ],
            ],
            'file_toggle_hide' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '切换文件首页展示状态',
                'desc' => '切换文件是否在首页展示。付费文件固定为隐藏状态，需先取消付费才能切换。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['hide', 'int', '切换后的值：0 展示，1 隐藏'],
                ],
            ],
            'file_set_password' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '设置文件访问密码',
                'desc' => '设置或清除文件访问密码。已有密码时必须提供原密码。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                    ['old_password', 'string', '否', '原密码，已有密码时必填'],
                    ['password', 'string', '是', '新密码，4-64 位；传空字符串表示清除密码'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['has_password', 'bool', '是否仍有密码'],
                ],
            ],
            'file_get_password' => [
                'module' => 'files', 'public' => false, 'method' => 'GET',
                'title' => '获取文件加密状态',
                'desc' => '获取当前用户文件是否已设置访问密码。密码以不可逆哈希存储，不返回明文。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['has_password', 'bool', '是否已设置访问密码'],
                ],
            ],
            'file_set_description' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '设置文件说明',
                'desc' => '保存文件说明文本，最大 50000 字节。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                    ['description', 'string', '是', '说明内容，传空字符串清空'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['description', 'string', '保存后的说明'],
                ],
            ],
            'file_get_description' => [
                'module' => 'files', 'public' => false, 'method' => 'GET',
                'title' => '获取文件说明',
                'desc' => '获取文件说明文本。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['description', 'string', '说明内容'],
                ],
            ],
            'file_set_price' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '设置文件付费价格',
                'desc' => '设置付费查看价格；价格为 0 表示取消付费。开启付费后文件自动设为隐藏，不在文件广场展示。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                    ['price', 'number', '是', '价格，0-999999.99'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['pay_enabled', 'int', '是否开启付费：0 否，1 是'],
                    ['pay_price', 'number', '价格'],
                    ['hide', 'int', '隐藏状态，与 pay_enabled 一致：0 展示，1 隐藏'],
                ],
            ],
            'file_batch_rename' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '批量重命名文件',
                'desc' => '按模板批量重命名。模板可使用 {i}（序号，从 1 开始）和 {name}（原文件名不含扩展名）。',
                'params' => [
                    ['file_ids', 'array<int>', '是', '文件 ID 列表'],
                    ['pattern', 'string', '是', '命名模板'],
                ],
                'returns' => [
                    ['renamed', 'int', '成功重命名数量'],
                ],
            ],
            'file_batch_set_password' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '批量设置文件访问密码',
                'desc' => '为多个文件统一设置访问密码，传空字符串表示清除密码。',
                'params' => [
                    ['file_ids', 'array<int>', '是', '文件 ID 列表'],
                    ['password', 'string', '是', '密码，4-64 位；空字符串表示清除'],
                ],
                'returns' => [
                    ['updated', 'int', '更新的文件数量'],
                ],
            ],
            'file_copy' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '复制单个文件',
                'desc' => '将文件复制到指定文件夹，新文件使用相同内容哈希并占用一份存储配额。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                    ['target_folder_id', 'int', '是', '目标文件夹 ID，0 为根目录'],
                ],
                'returns' => [
                    ['new_file_ids', 'array<int>', '新文件 ID 列表'],
                    ['count', 'int', '复制数量'],
                ],
            ],
            'file_batch_copy' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '批量复制文件',
                'desc' => '将多个文件复制到目标文件夹，复制前统一校验剩余存储空间。',
                'params' => [
                    ['file_ids', 'array<int>', '是', '文件 ID 列表'],
                    ['target_folder_id', 'int', '是', '目标文件夹 ID，0 为根目录'],
                ],
                'returns' => [
                    ['new_file_ids', 'array<int>', '新文件 ID 列表'],
                    ['count', 'int', '复制数量'],
                ],
            ],
            'file_move' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '移动文件',
                'desc' => '将多个文件移动到指定文件夹；目标文件夹存在同名文件时自动改名。',
                'params' => [
                    ['file_ids', 'array<int>', '是', '文件 ID 列表'],
                    ['target_folder_id', 'int', '是', '目标文件夹 ID，0 为根目录'],
                ],
                'returns' => [
                    ['moved', 'int', '成功移动数量'],
                ],
            ],
        ];
    }

    public static function recycleActions(): array
    {
        return [
            'recycle_list' => [
                'module' => 'files', 'public' => false, 'method' => 'GET',
                'title' => '获取回收站列表',
                'desc' => '分页获取当前用户回收站中的文件。',
                'params' => [
                    ['page', 'int', '否', '页码，默认 1'],
                    ['limit', 'int', '否', '每页数量，默认 20，最大 100'],
                ],
                'returns' => [
                    ['page', 'int', '当前页'],
                    ['limit', 'int', '每页数量'],
                    ['total', 'int', '总数'],
                    ['total_page', 'int', '总页数'],
                    ['list', 'array<File>', '回收站文件列表，含 deleted_at 与 purge_after'],
                ],
            ],
            'recycle_restore' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '恢复回收站文件',
                'desc' => '恢复文件并检查存储空间；原文件夹已被删除时恢复到根目录。',
                'params' => [
                    ['file_id', 'int', '是', '回收站中的文件 ID'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['folder_id', 'int', '恢复后的文件夹 ID'],
                    ['lifecycle_status', 'string', '固定为 active'],
                ],
            ],
            'recycle_purge' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '彻底删除回收站文件',
                'desc' => '永久删除回收站中的文件记录，并在无其他引用时删除物理存储。',
                'params' => [
                    ['file_id', 'int', '是', '回收站中的文件 ID'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['purged', 'bool', '是否已彻底删除'],
                ],
            ],
        ];
    }
}
