<?php

declare(strict_types=1);

namespace RainbowDrive\Message;

final class MessageThread
{
    public function __construct(public readonly array $messages)
    {
    }
    public static function fromRecords(array $messages): self
    {
        return new self($messages);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    public function isEmpty(): bool
    {
        return $this->messages === [];
    }

    public function count(): int
    {
        return count($this->messages);
    }

    public function root(): ?MessageRecord
    {
        return $this->messages[0] ?? null;
    }

    public function latest(): ?MessageRecord
    {
        $count = count($this->messages);
        return $count > 0 ? $this->messages[$count - 1] : null;
    }

    public function hasRecipientRole(MessageRole $role): bool
    {
        foreach ($this->messages as $message) {
            if ($message->recipientRole === $role) {
                return true;
            }
        }
        return false;
    }

    public function hasSenderRole(MessageRole $role): bool
    {
        foreach ($this->messages as $message) {
            if ($message->senderRole === $role) {
                return true;
            }
        }
        return false;
    }

    public function hasUnreadFor(MessageRole $role, int $uid): bool
    {
        foreach ($this->messages as $message) {
            if ($message->recipientRole === $role && $message->recipientUid === $uid && !$message->isRead) {
                return true;
            }
        }
        return false;
    }
    public function unreadIdsFor(MessageRole $role, int $uid): array
    {
        $ids = [];
        foreach ($this->messages as $message) {
            if ($message->recipientRole === $role && $message->recipientUid === $uid && !$message->isRead) {
                $ids[] = $message->id;
            }
        }
        return $ids;
    }

    public function active(): self
    {
        return new self(array_values(array_filter(
            $this->messages,
            static fn (MessageRecord $message): bool => !$message->isDeleted
        )));
    }

    public function latestByRecipientRole(MessageRole $role): ?MessageRecord
    {
        $latest = $this->root();
        foreach ($this->messages as $message) {
            if ($message->recipientRole === $role && ($latest === null || $message->id > $latest->id)) {
                $latest = $message;
            }
        }
        return $latest;
    }
    public function ids(): array
    {
        $ids = [];
        foreach ($this->messages as $message) {
            $ids[] = $message->id;
        }
        return $ids;
    }
}
