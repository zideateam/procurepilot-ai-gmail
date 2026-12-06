<?php

namespace App\Services\Gmail;

use RuntimeException;

class GmailApiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $statusCode = 0)
    {
        parent::__construct($message, $statusCode);
    }

    public function retryable(): bool
    {
        return $this->statusCode === 429 || $this->statusCode >= 500;
    }
}
