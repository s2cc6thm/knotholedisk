<?php

declare(strict_types=1);

namespace KnotholeDisk\WebDav;

use RuntimeException;
use KnotholeDisk\Http\Response;

final class WebDavException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message, $status);
    }

    public function toResponse(): Response
    {
        if ($this->getMessage() !== '') {
            return Response::text($this->getMessage(), $this->status);
        }
        return Response::empty($this->status);
    }
}
