<?php

namespace App\Services\Analysis;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class HttpAiAnalysisClient implements AiAnalysisClient
{
    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function analyze(array $payload): array
    {
        $baseUrl = rtrim((string) config('services.ai_analysis.base_url'), '/');
        $serviceKey = (string) config('services.ai_analysis.service_key');
        if ($baseUrl === '' || $serviceKey === '') {
            throw new AnalysisTransientException('AI analysis service is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders([
                    'X-ProcurePilot-Service-Key' => $serviceKey,
                    'X-Request-ID' => (string) $payload['request_id'],
                ])
                ->timeout((int) config('services.ai_analysis.timeout_seconds', 15))
                ->retry((int) config('services.ai_analysis.retry_times', 2), 200, function ($exception, $request) {
                    return $exception instanceof ConnectionException;
                }, throw: false)
                ->post("{$baseUrl}/v1/analyze-procurement", $payload);
        } catch (ConnectionException $exception) {
            throw new AnalysisTransientException('AI analysis service could not be reached.', 0, $exception);
        }

        if ($response->status() === 429 || $response->serverError()) {
            throw new AnalysisTransientException('AI analysis service is temporarily unavailable.');
        }
        if (! $response->successful()) {
            throw new AnalysisResponseException('AI analysis service rejected the request.');
        }

        $data = $response->json();
        if (! is_array($data) || ($data['request_id'] ?? null) !== $payload['request_id']
            || ! is_array($data['classification'] ?? null)
            || ! is_array($data['policy_citations'] ?? null)
            || ! in_array($data['status'] ?? null, ['analysis_completed', 'needs_review'], true)) {
            throw new AnalysisResponseException('AI analysis service returned an invalid response.');
        }

        return $data;
    }
}
