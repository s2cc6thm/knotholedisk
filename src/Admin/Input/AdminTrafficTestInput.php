<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminTrafficTestInput
{
    use RequestValues;

    public function __construct(
        public readonly string $accessType,
        public readonly int $fileId,
        public readonly string $fileHash,
        public readonly string $fileName,
        public readonly int $fileSize,
        public readonly string $fileType,
        public readonly int $ownerUid,
        public readonly int $visitorUid,
        public readonly string $visitorIp,
        public readonly int $trafficSize
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            accessType: self::postString($request, 'access_type'),
            fileId: self::postInt($request, 'file_id'),
            fileHash: self::postString($request, 'file_hash'),
            fileName: self::postString($request, 'file_name'),
            fileSize: self::postInt($request, 'file_size'),
            fileType: self::postString($request, 'file_type'),
            ownerUid: self::postInt($request, 'owner_uid'),
            visitorUid: self::postInt($request, 'visitor_uid'),
            visitorIp: self::postString($request, 'visitor_ip'),
            trafficSize: self::postInt($request, 'traffic_size')
        );
    }
}
