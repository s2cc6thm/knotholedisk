<?php

declare(strict_types=1);

namespace RainbowDrive\User\Input;

use RainbowDrive\Http\Input\RequestValues;
use RainbowDrive\Http\Request;

final class UserInboxPostInput
{
    use RequestValues;

    public function __construct(
        public readonly string $action,
        public readonly string $csrfToken,
        public readonly int $id,
        public readonly string $subject,
        public readonly string $content,
        public readonly string $humanVerifyPayload
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            action: self::postTrimmed($request, 'action'),
            csrfToken: self::postString($request, 'csrf_token'),
            id: self::postInt($request, 'id'),
            subject: self::postTrimmed($request, 'subject'),
            content: self::postTrimmed($request, 'content'),
            humanVerifyPayload: self::humanVerifyPayload($request)
        );
    }

    public function composeInput(): UserInboxComposeInput
    {
        return new UserInboxComposeInput($this->subject, $this->content, $this->humanVerifyPayload);
    }

    public function replyInput(): UserInboxReplyInput
    {
        return new UserInboxReplyInput($this->id, $this->content, $this->humanVerifyPayload);
    }

    public function deleteInput(): UserInboxDeleteInput
    {
        return new UserInboxDeleteInput($this->id);
    }
}
