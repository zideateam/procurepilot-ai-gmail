<?php

namespace App\Services\Extraction;

class ExtractionValidationException extends ExtractionException
{
    public function __construct(string $message, public readonly string $safeCode = 'EXTRACTION_INVALID_RESPONSE', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
