<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

final class MessageState
{
    public const ACTIVE = 0;
    public const DELETED = 1;
    public const UNREAD = 0;
    public const READ = 1;
}
