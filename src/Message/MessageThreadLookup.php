<?php

declare(strict_types=1);

namespace KnotholeDisk\Message;

final class MessageThreadLookup
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $code = '',
        public readonly string $msg = '',
        public readonly ?MessageRecord $root = null,
        public readonly ?MessageThread $thread = null,
        public readonly ?int $uid = null
    ) {
    }

    public static function found(MessageRecord $root, MessageThread $thread, ?int $uid = null): self
    {
        return new self(true, '', '', $root, $thread, $uid);
    }

    public static function failed(string $code, string $msg, ?MessageRecord $root = null): self
    {
        return new self(false, $code, $msg, $root);
    }
}
