<?php

declare(strict_types=1);

namespace RainbowDrive\Api\Manifest;

final class UploadManifest
{
    public static function actions(): array
    {
        return [
            'upload_prepare' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '上传准备',
                'desc' => '提交文件元信息。若相同 MD5 的文件已存在则直接秒传并返回文件对象；否则返回 ticket 进入分块上传或第三方直传流程。',
                'params' => [
                    ['name', 'string', '是', '文件名'],
                    ['hash', 'string', '是', '文件 MD5（32 位小写十六进制）'],
                    ['size', 'int', '是', '文件大小（字节）'],
                    ['folder_id', 'int', '否', '目标文件夹 ID，默认 0'],
                    ['hide', 'int', '否', '是否隐藏：0 展示，1 隐藏，默认 0'],
                    ['password', 'string', '否', '可选访问密码，4-64 位字母数字'],
                ],
                'returns' => [
                    ['mode', 'string', 'instant、multipart 或 third'],
                    ['completed', 'bool', '是否已完成（秒传为 true）'],
                    ['ticket', 'string', '后续上传凭证（非秒传时返回）'],
                    ['chunk_size', 'int', '分块大小（字节，multipart）'],
                    ['chunks', 'int', '分块总数（multipart）'],
                    ['upload', 'object', '第三方直传参数 url 与 post（third）'],
                    ['expires_in', 'int', 'ticket 有效期（秒）'],
                    ['file', 'File', '秒传成功时的文件对象'],
                ],
            ],
            'upload_part' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '上传分块',
                'desc' => 'multipart/form-data 方式上传一个分块。最后一块上传成功后服务端会校验大小与 MD5 并保存文件内容，之后调用 upload_complete 写入文件记录。',
                'params' => [
                    ['ticket', 'string', '是', 'upload_prepare 返回的 ticket'],
                    ['chunk', 'int', '是', '分块序号，从 1 开始'],
                    ['file', 'file', '是', '分块二进制内容'],
                ],
                'returns' => [
                    ['chunk', 'int', '当前分块序号'],
                    ['completed', 'bool', '是否已上传完所有分块'],
                ],
            ],
            'upload_complete' => [
                'module' => 'files', 'public' => false, 'method' => 'POST',
                'title' => '完成上传',
                'desc' => '所有分块上传完成或第三方直传完成后调用，校验存储文件并创建文件记录。',
                'params' => [
                    ['ticket', 'string', '是', 'upload_prepare 返回的 ticket'],
                ],
                'returns' => [
                    ['file', 'File', '创建完成的文件对象'],
                ],
            ],
        ];
    }
}
