<?php

namespace App\Services\Extraction;

interface ExtractionClient
{
    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function extract(array $payload): array;
}
