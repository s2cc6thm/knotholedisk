<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Upload;

use KnotholeDisk\Http\Request;

final class UploadCompleteInput
{
    public function __construct(
        public readonly string $hash,
        public readonly string $uploadId = ''
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self($request->postString('hash'), $request->postString('upload_id'));
    }
}
