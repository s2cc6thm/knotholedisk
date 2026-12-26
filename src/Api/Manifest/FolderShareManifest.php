<?php

declare(strict_types=1);

namespace KnotholeDisk\Api\Manifest;

final class FolderShareManifest
{
    public static function actions(): array
    {
        return [
            'folder_list' => [
                'module' => 'folders', 'public' => false, 'method' => 'GET',
                'title' => '获取文件夹列表',
                'desc' => '列出指定父文件夹下的子文件夹；提供 kw 时在全部文件夹中搜索。',
                'params' => [
                    ['parent_id', 'int', '否', '父文件夹 ID，默认 0'],
                    ['kw', 'string', '否', '文件夹名称关键词'],
                ],
                'returns' => [
                    ['parent_id', 'int', '父文件夹 ID'],
                    ['keyword', 'string', '搜索关键词'],
                    ['path', 'array', '当前路径节点列表，每项包含 folder_id、parent_id、name'],
                    ['folders', 'array<Folder>', '文件夹对象列表'],
                ],
            ],
            'folder_create' => [
                'module' => 'folders', 'public' => false, 'method' => 'POST',
                'title' => '创建文件夹',
                'desc' => '在指定父文件夹下创建文件夹，同级不允许重名。',
                'params' => [
                    ['name', 'string', '是', '文件夹名称'],
                    ['parent_id', 'int', '否', '父文件夹 ID，默认 0'],
                ],
                'returns' => [
                    ['folder', 'Folder', '新建的文件夹对象'],
                ],
            ],
            'folder_rename' => [
                'module' => 'folders', 'public' => false, 'method' => 'POST',
                'title' => '重命名文件夹',
                'desc' => '修改文件夹名称，同级不允许重名。',
                'params' => [
                    ['folder_id', 'int', '是', '文件夹 ID'],
                    ['new_name', 'string', '是', '新名称'],
                ],
                'returns' => [
                    ['folder', 'Folder', '更新后的文件夹对象'],
                ],
            ],
            'folder_delete' => [
                'module' => 'folders', 'public' => false, 'method' => 'POST',
                'title' => '删除文件夹',
                'desc' => '递归删除文件夹及其子文件夹，其中的文件移入回收站。',
                'params' => [
                    ['folder_id', 'int', '是', '文件夹 ID'],
                ],
                'returns' => [
                    ['deleted_files', 'int', '移入回收站的文件数'],
                    ['deleted_folders', 'int', '删除的文件夹数'],
                ],
            ],
            'folder_sort' => [
                'module' => 'folders', 'public' => false, 'method' => 'POST',
                'title' => '设置文件夹排序值',
                'desc' => '设置文件夹排序值，数值越大越靠前（仅影响展示顺序）。',
                'params' => [
                    ['folder_id', 'int', '是', '文件夹 ID'],
                    ['sort', 'int', '是', '排序值，1-999'],
                ],
                'returns' => [
                    ['folder_id', 'int', '文件夹 ID'],
                    ['sort', 'int', '排序值'],
                ],
            ],
            'folder_move' => [
                'module' => 'folders', 'public' => false, 'method' => 'POST',
                'title' => '移动文件夹或文件',
                'desc' => '将文件夹和/或文件移动到目标文件夹，禁止移动到自身或子文件夹。',
                'params' => [
                    ['folder_ids', 'array<int>', '否', '文件夹 ID 列表'],
                    ['file_ids', 'array<int>', '否', '文件 ID 列表'],
                    ['target_folder_id', 'int', '是', '目标文件夹 ID，0 为根目录'],
                ],
                'returns' => [
                    ['moved_folders', 'int', '成功移动的文件夹数'],
                    ['moved_files', 'int', '成功移动的文件数'],
                ],
            ],
            'folder_share_get' => [
                'module' => 'folders', 'public' => false, 'method' => 'POST',
                'title' => '获取文件夹分享设置',
                'desc' => '获取文件夹分享密钥、密码与公告；尚未生成分享密钥时自动生成。',
                'params' => [
                    ['folder_id', 'int', '是', '文件夹 ID'],
                ],
                'returns' => [
                    ['folder', 'Folder', '含 share_pwd 的文件夹对象'],
                ],
            ],
            'folder_share_set' => [
                'module' => 'folders', 'public' => false, 'method' => 'POST',
                'title' => '保存文件夹分享设置',
                'desc' => '设置文件夹分享访问密码和公告。',
                'params' => [
                    ['folder_id', 'int', '是', '文件夹 ID'],
                    ['share_need_pwd', 'int', '否', '是否需要访问密码：0 否，1 是'],
                    ['share_pwd', 'string', '否', '访问密码；开启密码时必填，最长 64 字符'],
                    ['share_notice', 'string', '否', '分享页公告，最长 20000 字节'],
                ],
                'returns' => [
                    ['folder', 'Folder', '更新后的文件夹分享对象'],
                ],
            ],
            'file_share_get' => [
                'module' => 'shares', 'public' => false, 'method' => 'GET',
                'title' => '获取文件分享设置',
                'desc' => '获取文件分享配置与链接。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                ],
                'returns' => [
                    ['file', 'File', '文件对象'],
                ],
            ],
            'file_share_set' => [
                'module' => 'shares', 'public' => false, 'method' => 'POST',
                'title' => '保存文件分享设置',
                'desc' => '开启或关闭直链与普通分享，设置公告和有效期。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                    ['share_type', 'int', '否', '分享类型：0 直链，1 普通分享'],
                    ['direct_share_enabled', 'int', '否', '是否开启直链：0 否，1 是'],
                    ['normal_share_enabled', 'int', '否', '是否开启普通分享：0 否，1 是'],
                    ['share_notice', 'string', '否', '分享页公告，最长 20000 字节'],
                    ['expiry', 'string', '否', '有效期：permanent、7d、30d；不传保持当前设置'],
                ],
                'returns' => [
                    ['file', 'File', '更新后的文件对象'],
                ],
            ],
            'file_share_revoke' => [
                'module' => 'shares', 'public' => false, 'method' => 'POST',
                'title' => '撤销文件分享',
                'desc' => '关闭直链与普通分享并清除分享密钥和有效期。',
                'params' => [
                    ['file_id', 'int', '是', '文件 ID'],
                ],
                'returns' => [
                    ['file_id', 'int', '文件 ID'],
                    ['revoked', 'bool', '是否撤销'],
                ],
            ],
            'share_list' => [
                'module' => 'shares', 'public' => false, 'method' => 'GET',
                'title' => '获取我的分享列表',
                'desc' => '列出当前用户开启分享的文件和文件夹。',
                'params' => [],
                'returns' => [
                    ['files', 'array<File>', '分享中的文件'],
                    ['folders', 'array<Folder>', '分享中的文件夹'],
                ],
            ],
            'transfer_preview' => [
                'module' => 'shares', 'public' => false, 'method' => 'POST',
                'title' => '转存预览',
                'desc' => '解析文件直链、文件分享链接或文件夹分享链接，返回转存所需信息。',
                'params' => [
                    ['url', 'string', '是', '文件或文件夹链接'],
                ],
                'returns' => [
                    ['type', 'string', 'file 或 folder'],
                    ['name', 'string', '名称'],
                    ['size', 'int', '文件大小时返回'],
                    ['folder_count', 'int', '文件夹时返回子文件夹数量'],
                    ['file_count', 'int', '文件夹时返回文件数量'],
                    ['need_password', 'bool', '是否需要访问密码'],
                    ['source', 'string', '来源标识（文件为 hash，文件夹为 share_key）'],
                ],
            ],
            'transfer' => [
                'module' => 'shares', 'public' => false, 'method' => 'POST',
                'title' => '转存文件或文件夹',
                'desc' => '将分享内容复制到当前用户的目标文件夹，自动处理重名并校验空间配额。',
                'params' => [
                    ['url', 'string', '是', '文件或文件夹链接'],
                    ['password', 'string', '否', '访问密码，来源需要密码时必填'],
                    ['target_folder_id', 'int', '否', '目标文件夹 ID，默认 0'],
                ],
                'returns' => [
                    ['success_count', 'int', '成功转存数量'],
                    ['fail_count', 'int', '失败数量'],
                    ['file_id', 'int', '文件转存时返回新文件 ID'],
                    ['folder_id', 'int', '文件夹转存时返回新文件夹 ID'],
                    ['name', 'string', '新名称'],
                    ['folders', 'int', '文件夹转存时创建的文件夹总数'],
                    ['files', 'int', '文件夹转存时创建的文件总数'],
                ],
            ],
        ];
    }
}
