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

        $items = [];
        foreach ($fields['items']['value'] as $item) {
            if (! is_array($item) || ! is_string($item['description'] ?? null) || trim($item['description']) === ''
                || ! is_numeric($item['quantity'] ?? null) || (float) $item['quantity'] <= 0) {
                return null;
            }
            $items[] = [
                'description' => trim($item['description']),
                'quantity' => (string) $item['quantity'],
                'unit_price' => isset($item['unit_price']) && is_numeric($item['unit_price']) ? (string) $item['unit_price'] : null,
            ];
        }
        if ($items === []) {
            return null;
        }

        return [
            'request_id' => $job->idempotency_key,
            'organization_id' => $message->connection->organization_id,
            'permissions' => ['policy.read'],
            'department' => $fields['department']['value'] ?? null,
            'supplier' => $fields['supplier']['value'] ?? null,
            'currency' => $fields['currency']['value'] ?? null,
            'total' => $fields['total']['value'] ?? null,
            'items' => $items,
        ];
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
