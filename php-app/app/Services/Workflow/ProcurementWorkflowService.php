<?php

namespace App\Services\Workflow;

use App\Models\AuditEvent;
use App\Models\ExtractionResult;
use App\Models\IngestionJob;
use App\Models\ProcessingError;
use App\Services\Analysis\AiAnalysisClient;
use App\Services\Analysis\AnalysisResponseException;
use App\Services\Analysis\AnalysisTransientException;

class ProcurementWorkflowService
{
    public function __construct(private AiAnalysisClient $analysis) {}

    public function process(IngestionJob $job): IngestionJob
    {
        $job->refresh();
        if (in_array($job->workflow_stage, ['DRAFT_OR_REVIEW', 'NEEDS_REVIEW'], true)) {
            return $job;
        }

        $extraction = ExtractionResult::where('gmail_message_id', $job->gmail_message_id)->first();
        if (! $extraction || $extraction->status !== 'READY_FOR_CHECKS') {
            return $this->markForReview($job, 'extraction_not_ready');
        }

        $payload = $this->payload($job, $extraction);
        if ($payload === null) {
            return $this->markForReview($job, 'invalid_sanitized_fields');
        }

        $job->update(['status' => 'ANALYSIS_QUEUED', 'workflow_stage' => 'ANALYSIS_QUEUED']);

        try {
            $result = $this->analysis->analyze($payload);
        } catch (AnalysisTransientException $exception) {
            $job->increment('attempt_count');
            $job->update(['status' => 'RENDER_RETRYABLE', 'workflow_stage' => 'RENDER_RETRYABLE']);
            $this->error($job, 'render_unavailable', true);

            throw $exception;
        } catch (AnalysisResponseException $exception) {
            return $this->markForReview($job, 'invalid_render_response');
        }

        $job->update(['status' => 'ANALYZED', 'workflow_stage' => 'ANALYZED', 'analysis_result' => [
            'status' => (string) ($result['status'] ?? 'analysis_completed'),
            'classification' => $result['classification'] ?? null,
            'policy_citations' => $result['policy_citations'] ?? [],
            'policy_abstained' => (bool) ($result['policy_abstained'] ?? false),
        ]]);
        $job->update([
            'status' => 'DRAFT_OR_REVIEW',
            'workflow_stage' => 'DRAFT_OR_REVIEW',
            'completed_at' => now(),
        ]);
        AuditEvent::create([
            'organization_id' => $payload['organization_id'],
            'actor_user_id' => null,
            'event_type' => 'workflow.render_analyzed',
            'auditable_type' => IngestionJob::class,
            'auditable_id' => $job->id,
            'metadata' => [
                'trace_id' => $payload['request_id'],
                'category' => $result['classification']['category'] ?? null,
                'model_version' => $result['classification']['model_version'] ?? null,
                'policy_citation_count' => count($result['policy_citations']),
                'needs_human_review' => true,
            ],
            'occurred_at' => now(),
        ]);

        return $job->fresh();
    }

    public function markRetriesExhausted(IngestionJob $job): IngestionJob
    {
        return $this->markForReview($job, 'render_retries_exhausted');
    }

    /** @return array<string, mixed>|null */
    private function payload(IngestionJob $job, ExtractionResult $extraction): ?array
    {
        $message = $job->message()->with('connection')->first();
        $fields = $extraction->extracted_fields['fields'] ?? null;
        if (! $message || ! is_array($fields) || ! isset($fields['items']['value']) || ! is_array($fields['items']['value'])) {
            return null;
        }

        $currency = $this->currency($fields['currency']['value'] ?? null);
        $total = $this->decimal($fields['total']['value'] ?? null, $currency, true);
        $department = $this->nullableText($fields['department']['value'] ?? null, 120);
        $supplier = $this->nullableText($fields['supplier']['value'] ?? null, 200);
        if ($currency === null || $total === null || ($fields['department']['value'] ?? null) !== null && $department === null || ($fields['supplier']['value'] ?? null) !== null && $supplier === null) {
            return null;
        }

        $items = [];
        foreach ($fields['items']['value'] as $item) {
            $quantity = is_array($item) ? $this->decimal($item['quantity'] ?? null) : null;
            $unitPrice = is_array($item) ? $this->decimal($item['unit_price'] ?? null, $currency, true) : null;
            if (! is_array($item) || ! is_string($item['description'] ?? null) || trim($item['description']) === ''
                || $quantity === null || bccomp($quantity, '0', 2) !== 1
                || array_key_exists('unit_price', $item) && $item['unit_price'] !== null && $unitPrice === null) {
                return null;
            }
            $items[] = [
                'description' => trim($item['description']),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
            ];
        }
        if ($items === []) {
            return null;
        }

        return [
            'request_id' => $job->idempotency_key,
            'organization_id' => $message->connection->organization_id,
            'permissions' => ['policy.read'],
            'department' => $department,
            'supplier' => $supplier,
            'currency' => $currency,
            'total' => $total,
            'items' => $items,
        ];
    }

    private function currency(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^[A-Z]{3}$/', trim($value))) {
            return null;
        }

        return trim($value);
    }

    private function decimal(mixed $value, ?string $currency = null, bool $allowCurrencyPrefix = false): ?string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }
        $normalized = trim((string) $value);
        if ($allowCurrencyPrefix && $currency !== null) {
            $normalized = preg_replace('/^'.preg_quote($currency, '/').'\s+/i', '', $normalized) ?? '';
        }
        $normalized = str_replace(',', '', $normalized);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return ltrim($whole, '0') === '' ? '0.'.str_pad($fraction, 2, '0') : ltrim($whole, '0').'.'.str_pad($fraction, 2, '0');
    }

    private function nullableText(mixed $value, int $maximumLength): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $maximumLength) {
            return null;
        }

        return trim($value);
    }

    private function markForReview(IngestionJob $job, string $code): IngestionJob
    {
        $job->update(['status' => 'NEEDS_REVIEW', 'workflow_stage' => 'NEEDS_REVIEW', 'completed_at' => now()]);
        $this->error($job, $code, false);

        return $job->fresh();
    }

    private function error(IngestionJob $job, string $code, bool $retryable): void
    {
        ProcessingError::create([
            'gmail_message_id' => $job->gmail_message_id,
            'ingestion_job_id' => $job->id,
            'stage' => 'render_analysis',
            'error_code' => $code,
            'sanitized_detail' => null,
            'retryable' => $retryable,
            'occurred_at' => now(),
        ]);
    }
}
