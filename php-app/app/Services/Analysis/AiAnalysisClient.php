<?php

namespace App\Services\Analysis;

interface AiAnalysisClient
{
    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function analyze(array $payload): array;
}
