<?php

namespace App\Services\Procurement;

use RuntimeException;

class BusinessRuleViolation extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
