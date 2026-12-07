<?php

namespace App\Services\Extraction;

class FakeExtractionClient implements ExtractionClient
{
    /** @param array<string, mixed>|\Throwable $response */
    public function __construct(private array|\Throwable $response)
    {
    }

    public function extract(array $payload): array
    {
        if ($this->response instanceof \Throwable) {
            throw $this->response;
        }
        return $this->response;
    }
}
