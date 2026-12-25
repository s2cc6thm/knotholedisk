<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileShareUpdate;
use RainbowDrive\File\GuestDriveService;

final class DriveGuestActionService
{
    public function __construct(private GuestDriveService $guest)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function dispatch(string $action, ApiInput $in): array
    {
        return match ($action) {
            'list' => $this->list($in),
            'rename_file' => $this->okWith('重命名成功', fn () => $this->guest->renameFile($in->int('file_id', 0), $in->string('new_name'))),
            'get_password' => ['code' => ApiCode::OK->value, 'password' => $this->guest->getPassword($in->int('file_id', 0))],
            'set_password' => $this->okWith('密码设置成功', fn () => $this->guest->setPassword($in->int('file_id', 0), $in->string('password'), $in->string('old_password'))),
            'get_description' => ['code' => ApiCode::OK->value, 'description' => $this->guest->getDescription($in->int('file_id', 0))],
            'set_description' => $this->okWith('保存成功', fn () => $this->guest->setDescription($in->int('file_id', 0), $in->string('description'))),
            'get_file_share_info' => ['code' => ApiCode::OK->value, 'data' => $this->guest->getShareInfo($in->int('file_id', 0))],
            'set_file_share' => ['code' => ApiCode::OK->value, 'msg' => '保存成功', 'data' => $this->guest->setShareInfo($in->int('file_id', 0), FileShareUpdate::fromArray($in->all()))],
            'batch_delete' => $this->batchDelete($in),
            default => ApiHelper::fail('请先登录', ApiCode::UNAUTHORIZED->value),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function list(ApiInput $in): array
    {
        return [
            'code' => ApiCode::OK->value,
            'folders' => [],
            'files' => $this->guest->listFiles($in->int('parent_id', 0), trim($in->string('kw'))),
            'path' => [],
            'quota' => ['code' => ApiCode::OK->value],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function batchDelete(ApiInput $in): array
    {
        $fileIds = isset($in->all()['file_ids']) && is_array($in->all()['file_ids']) ? $in->all()['file_ids'] : [];
        $res = $this->guest->batchDelete($fileIds);
        return ['code' => ApiCode::OK->value, 'msg' => '成功删除 ' . $res['success'] . ' 项，失败 ' . $res['fail'] . ' 项'];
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
