<?php

declare(strict_types=1);

namespace RainbowDrive\User\Upload;

use RainbowDrive\Http\Request;

final class UploadCompleteInput
{
    public function __construct(
        public readonly string $hash
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self($request->postString('hash'));
    }
}
