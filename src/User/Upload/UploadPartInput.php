<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Upload;

use KnotholeDisk\Http\Request;

final class UploadPartInput
{
    public function __construct(
        public readonly string $hash,
        public readonly int $chunk,
        public readonly ?UploadedFile $file,
        public readonly string $uploadId = ''
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            hash: $request->postString('hash'),
            chunk: $request->postInt('chunk'),
            file: UploadedFile::fromRequest($request, 'file'),
            uploadId: $request->postString('upload_id')
        );
    }

    public static function fromValues(array $post, array $files): self
    {
        $file = $files['file'] ?? null;
        return new self(
            hash: is_scalar($post['hash'] ?? null) ? trim((string) $post['hash']) : '',
            chunk: is_scalar($post['chunk'] ?? null) ? (int) $post['chunk'] : 0,
            file: is_array($file) ? UploadedFile::fromArray($file) : null,
            uploadId: is_scalar($post['upload_id'] ?? null) ? trim((string) $post['upload_id']) : ''
        );
    }
}
