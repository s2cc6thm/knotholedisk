<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

enum AnnouncementType: int
{
    case NORMAL = 1;
    case IMPORTANT = 2;
    case URGENT = 3;

    public function label(): string
    {
        return match ($this) {
            self::NORMAL => '公告',
            self::IMPORTANT => '重要',
            self::URGENT => '紧急',
        };
    }
}
