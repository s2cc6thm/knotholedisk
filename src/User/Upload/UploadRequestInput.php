<?php

declare(strict_types=1);

namespace KnotholeDisk\User\Upload;

use KnotholeDisk\Http\Request;

final class UploadRequestInput
{
    public function __construct(
        public readonly ?string $act,
        public readonly ?string $csrfToken,
        public readonly UploadPrecheckInput $precheck,
        public readonly UploadPartInput $part,
        public readonly UploadCompleteInput $complete
    ) {
    }

    public static function fromRequest(Request $request, ?string $act): self
    {
        $token = $request->post('csrf_token');
        return new self(
            act: $act,
            csrfToken: is_scalar($token) ? (string) $token : null,
            precheck: UploadPrecheckInput::fromRequest($request),
            part: UploadPartInput::fromRequest($request),
            complete: UploadCompleteInput::fromRequest($request)
        );
    }

    public static function fromValues(?string $act, array $post, array $files): self
    {
        $token = $post['csrf_token'] ?? null;
        return new self(
            act: $act,
            csrfToken: is_scalar($token) ? (string) $token : null,
            precheck: UploadPrecheckInput::fromValues($post),
            part: UploadPartInput::fromValues($post, $files),
            complete: new UploadCompleteInput(
                is_scalar($post['hash'] ?? null) ? trim((string) $post['hash']) : '',
                is_scalar($post['upload_id'] ?? null) ? trim((string) $post['upload_id']) : ''
            )
        );
    }
}
