<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;

final class DriveUserActionService
{
    public function __construct(private DriveServiceFactory $services)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function dispatch(string $action, ApiInput $in): array
    {
        return match ($action) {
            'create' => $this->createFolder($in),
            'rename' => $this->okWith('重命名成功', fn () => $this->services->folders()->folderRename($this->payload([
                'folder_id' => $in->int('folder_id', 0),
                'new_name' => $in->raw('new_name', ''),
            ]))),
            'delete' => $this->deleteFolder($in),
            'batch_delete' => $this->batchDelete($in),
            'sort' => $this->okWith('排序设置成功', fn () => $this->services->folders()->folderSort($this->payload([
                'folder_id' => $in->int('folder_id', 0),
                'sort' => $in->int('sort', 0),
            ]))),
            'move' => $this->move($in),
            'get_share_info' => ['code' => ApiCode::OK->value, 'data' => $this->services->folders()->folderShareGet($this->payload(['folder_id' => $in->int('folder_id', 0)]))],
            'set_share' => $this->setFolderShare($in),
            'rename_file' => $this->okWith('重命名成功', fn () => $this->services->files()->fileRename($this->payload([
                'file_id' => $in->int('file_id', 0),
                'new_name' => $in->raw('new_name', ''),
            ]))),
            'get_password' => ['code' => ApiCode::OK->value, 'password' => $this->services->files()->fileGetPassword($this->payload(['file_id' => $in->int('file_id', 0)]))['password']],
            'set_password' => $this->okWith('密码设置成功', fn () => $this->services->files()->fileSetPassword($this->payload([
                'file_id' => $in->int('file_id', 0),
                'password' => $in->raw('password', ''),
                'old_password' => $in->raw('old_password', ''),
            ]))),
            'get_description' => ['code' => ApiCode::OK->value, 'description' => $this->services->files()->fileGetDescription($this->payload(['file_id' => $in->int('file_id', 0)]))['description']],
            'set_description' => $this->okWith('保存成功', fn () => $this->services->files()->fileSetDescription($this->payload([
                'file_id' => $in->int('file_id', 0),
                'description' => $in->raw('description', ''),
            ]))),
            'batch_rename' => $this->batchRename($in),
            'batch_set_password' => $this->batchSetPassword($in),
            'batch_copy' => $this->batchCopy($in),
            'get_file_share_info' => ['code' => ApiCode::OK->value, 'data' => $this->services->files()->fileShareGet($this->payload(['file_id' => $in->int('file_id', 0)]))],
            'set_file_share' => $this->setFileShare($in),
            'transfer_preview' => array_merge(['code' => ApiCode::OK->value], $this->services->transfer()->transferPreview($this->payload([
                'url' => $in->raw('url', ''),
            ]))),
            'transfer' => array_merge(
                ['code' => ApiCode::OK->value, 'msg' => '转存成功'],
                $this->services->transfer()->transfer($this->payload([
                    'url' => $in->raw('url', ''),
                    'password' => $in->raw('password', ''),
                    'target_folder_id' => $in->int('target_folder_id', 0),
                ]))
            ),
            'list' => array_merge(['code' => ApiCode::OK->value], $this->services->folders()->legacyWebList($in->int('parent_id', 0), trim($in->string('kw')))),
            default => ApiHelper::fail('未知操作', ApiCode::INVALID_PARAM->value),
        };
    }

    /**
     * @param array<string, mixed> $values
     */
    private function payload(array $values): ApiInput
    {
        return ApiInput::fromArray($values);
    }

    /**
     * @return array<string, mixed>
     */
    private function createFolder(ApiInput $in): array
    {
        $res = $this->services->folders()->folderCreate($this->payload([
            'name' => $in->raw('name', ''),
            'parent_id' => $in->int('parent_id', 0),
        ]));
        return ['code' => ApiCode::OK->value, 'msg' => '创建成功', 'folder_id' => (int) ($res['folder_id'] ?? 0)];
    }

    /**
     * @return array<string, mixed>
     */
    private function deleteFolder(ApiInput $in): array
    {
        $res = $this->services->folders()->folderDelete($this->payload(['folder_id' => $in->int('folder_id', 0)]));
        return [
            'code' => ApiCode::OK->value,
            'msg' => '删除成功',
            'deleted_files' => $res['deleted_files'],
            'deleted_folders' => $res['deleted_folders'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function batchDelete(ApiInput $in): array
    {
        $res = $this->services->files()->fileBatchDelete($this->payload([
            'file_ids' => $in->raw('file_ids', []),
            'folder_ids' => $in->raw('folder_ids', []),
        ]));
        $success = (int) $res['deleted_files'] + (int) $res['deleted_folders'];
        return ['code' => ApiCode::OK->value, 'msg' => '成功删除 ' . $success . ' 项，失败 ' . (int) $res['failed'] . ' 项'];
    }

    /**
     * @return array<string, mixed>
     */
    private function move(ApiInput $in): array
    {
        $res = $this->services->folders()->folderMove($this->payload([
            'target_folder_id' => $in->int('target_folder_id', 0),
            'folder_ids' => $in->raw('folder_ids', []),
            'file_ids' => $in->raw('file_ids', []),
        ]));
        return ['code' => ApiCode::OK->value, 'msg' => '成功移动 ' . ((int) $res['moved_folders'] + (int) $res['moved_files']) . ' 项'];
    }

    /**
     * @return array<string, mixed>
     */
    private function setFolderShare(ApiInput $in): array
    {
        $res = $this->services->folders()->folderShareSet($this->payload([
            'folder_id' => $in->int('folder_id', 0),
            'share_need_pwd' => $in->int('share_need_pwd', 0),
            'share_pwd' => $in->raw('share_pwd', ''),
            'share_notice' => $in->raw('share_notice', ''),
        ]));
        return ['code' => ApiCode::OK->value, 'msg' => '保存成功', 'share_key' => $res['share_key']];
    }

    /**
     * @return array<string, mixed>
     */
    private function batchRename(ApiInput $in): array
    {
        $res = $this->services->files()->fileBatchRename($this->payload([
            'file_ids' => $in->raw('file_ids', []),
            'pattern' => $in->raw('pattern', ''),
        ]));
        return ['code' => ApiCode::OK->value, 'msg' => '成功重命名 ' . (int) ($res['renamed'] ?? 0) . ' 个文件'];
    }

    /**
     * @return array<string, mixed>
     */
    private function batchSetPassword(ApiInput $in): array
    {
        $res = $this->services->files()->fileBatchSetPassword($this->payload([
            'file_ids' => $in->raw('file_ids', []),
            'password' => $in->raw('password', ''),
        ]));
        return ['code' => ApiCode::OK->value, 'msg' => '批量设置成功', 'updated' => (int) ($res['updated'] ?? 0)];
    }

    /**
     * @return array<string, mixed>
     */
    private function batchCopy(ApiInput $in): array
    {
        $res = $this->services->files()->fileBatchCopy($this->payload([
            'file_ids' => $in->raw('file_ids', []),
            'target_folder_id' => $in->int('target_folder_id', 0),
        ]));
        return ['code' => ApiCode::OK->value, 'msg' => '成功复制 ' . (int) ($res['count'] ?? 0) . ' 个文件'];
    }

    /**
     * @return array<string, mixed>
     */
    private function setFileShare(ApiInput $in): array
    {
        $expiry = $in->raw('expiry');
        $res = $this->services->files()->fileShareSet($this->payload([
            'file_id' => $in->int('file_id', 0),
            'share_type' => $in->raw('share_type', 0),
            'share_notice' => $in->raw('share_notice', ''),
            'direct_share_enabled' => $in->has('direct_share_enabled') ? $in->int('direct_share_enabled', 0) : 0,
            'normal_share_enabled' => $in->has('normal_share_enabled') ? $in->int('normal_share_enabled', 0) : 0,
            'expiry' => trim($expiry === null ? 'keep' : $in->string('expiry')),
        ]));
        return ['code' => ApiCode::OK->value, 'msg' => '保存成功', 'data' => $res];
    }

    /**
     * @return array{code: int, msg: string}
     */
    private function okWith(string $message, callable $callback): array
    {
        $callback();
        return ['code' => ApiCode::OK->value, 'msg' => $message];
    }
}
