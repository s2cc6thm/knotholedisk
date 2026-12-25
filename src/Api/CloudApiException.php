<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use Exception;

class CloudApiException extends Exception
{
    public function __construct(string $message, int $code = -1)
    {
        parent::__construct($message, $code);
    }
}
