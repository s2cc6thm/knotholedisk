<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

final class AdminFileRow
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $hash,
        public readonly string $type,
        public readonly int $uid,
        public readonly string $ip,
        public readonly string $addtime,
        public readonly int $block,
        public readonly string $sizeText,
        public readonly string $tone,
        public readonly string $icon,
        public readonly string $viewUrl
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'hash' => $this->hash,
            'type' => $this->type,
            'uid' => $this->uid,
            'ip' => $this->ip,
            'addtime' => $this->addtime,
            'block' => $this->block,
            'size_text' => $this->sizeText,
            'tone' => $this->tone,
            'icon' => $this->icon,
            'view_url' => $this->viewUrl,
        ];
    }
}
