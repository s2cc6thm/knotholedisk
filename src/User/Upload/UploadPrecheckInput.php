<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Upload;

use KnotholeDisk\Http\Request;

final class UploadPrecheckInput
{
    public function __construct(
        public readonly string $name,
        public readonly string $hash,
        public readonly int $size,
        public readonly int $show,
        public readonly int $isPwd,
        public readonly string $pwd,
        public readonly int $folderId
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return self::fromValues($request->post);
    }

    public static function fromValues(array $post): self
    {
        $name = $post['name'] ?? '';
        $hash = $post['hash'] ?? '';
        $pwd = $post['pwd'] ?? '';
        $size = $post['size'] ?? null;
        $show = $post['show'] ?? null;
        $isPwd = $post['ispwd'] ?? null;
        $folderId = $post['folder_id'] ?? null;
        return new self(
            name: is_scalar($name) ? (string) $name : '',
            hash: is_scalar($hash) ? (string) $hash : '',
            size: is_scalar($size) ? (int) $size : 0,
            show: array_key_exists('show', $post) && is_scalar($show) ? (int) $show : 1,
            isPwd: is_scalar($isPwd) ? (int) $isPwd : 0,
            pwd: is_scalar($pwd) ? (string) $pwd : '',
            folderId: is_scalar($folderId) ? max(0, (int) $folderId) : 0
        );
    }
}
