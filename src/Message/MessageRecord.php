<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

final class MessageRecord
{
    public function __construct(
        public readonly int $id,
        public readonly int $recipientUid,
        public readonly MessageRole $recipientRole,
        public readonly int $senderUid,
        public readonly MessageRole $senderRole,
        public readonly string $title,
        public readonly string $content,
        public readonly ?int $replyTo,
        public readonly bool $isRead,
        public readonly bool $isDeleted,
        public readonly string $createdAt,
        public readonly ?string $username = null,
        public readonly ?string $nickname = null,
        public readonly ?string $faceimg = null
    ) {
    }

    public static function fromRow(array $row): self
    {
        $recipientRoleRaw = (string) ($row['recipient_role'] ?? MessageRole::SYSTEM->value);
        $senderRoleRaw = (string) ($row['sender_role'] ?? MessageRole::SYSTEM->value);
        $replyTo = $row['reply_to'] ?? null;
        return new self(
            id: (int) ($row['id'] ?? 0),
            recipientUid: (int) ($row['recipient_uid'] ?? 0),
            recipientRole: MessageRole::tryFrom($recipientRoleRaw) ?? MessageRole::SYSTEM,
            senderUid: (int) ($row['sender_uid'] ?? 0),
            senderRole: MessageRole::tryFrom($senderRoleRaw) ?? MessageRole::SYSTEM,
            title: (string) ($row['title'] ?? ''),
            content: (string) ($row['content'] ?? ''),
            replyTo: $replyTo !== null && $replyTo !== '' && (int) $replyTo > 0 ? (int) $replyTo : null,
            isRead: intval($row['is_read'] ?? MessageState::UNREAD) === MessageState::READ,
            isDeleted: intval($row['is_deleted'] ?? MessageState::ACTIVE) === MessageState::DELETED,
            createdAt: (string) ($row['created_at'] ?? ''),
            username: isset($row['username']) ? (string) $row['username'] : null,
            nickname: isset($row['nickname']) ? (string) $row['nickname'] : null,
            faceimg: isset($row['faceimg']) ? (string) $row['faceimg'] : null
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'recipient_uid' => $this->recipientUid,
            'recipient_role' => $this->recipientRole->value,
            'sender_uid' => $this->senderUid,
            'sender_role' => $this->senderRole->value,
            'title' => $this->title,
            'content' => $this->content,
            'reply_to' => $this->replyTo,
            'is_read' => $this->isRead ? MessageState::READ : MessageState::UNREAD,
            'is_deleted' => $this->isDeleted ? MessageState::DELETED : MessageState::ACTIVE,
            'created_at' => $this->createdAt,
            'username' => $this->username,
            'nickname' => $this->nickname,
            'faceimg' => $this->faceimg,
        ];
    }
}
