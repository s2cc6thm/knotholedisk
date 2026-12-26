<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin\Input;

use KnotholeDisk\Http\Input\RequestValues;
use KnotholeDisk\Http\Request;

final class AdminAnnouncementInput
{
    use RequestValues;

    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $content,
        public readonly int $type,
        public readonly int $status,
        public readonly int $sort,
        public readonly ?string $startTime,
        public readonly ?string $endTime
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $start = self::postString($request, 'start_time');
        $end = self::postString($request, 'end_time');
        return new self(
            id: self::postInt($request, 'id'),
            title: self::postString($request, 'title'),
            content: self::postString($request, 'content'),
            type: self::postInt($request, 'type'),
            status: self::postInt($request, 'status'),
            sort: self::postInt($request, 'sort'),
            startTime: !empty($start) ? $start : null,
            endTime: !empty($end) ? $end : null
        );
    }
}
