<?php

namespace App\Services\Workflow;

use App\Models\AuditEvent;
use App\Models\ExtractionResult;
use App\Models\IngestionJob;
use App\Services\Analysis\AiAnalysisClient;
use Illuminate\Support\Str;

class ProcurementWorkflowService
{
    public function __construct(private AiAnalysisClient $analysis) {}

    public function process(IngestionJob $job): IngestionJob
    {
        $extraction = ExtractionResult::where('gmail_message_id', $job->gmail_message_id)->first();
        if (! $extraction || $extraction->status !== 'READY_FOR_CHECKS') { $job->update(['status' => 'NEEDS_REVIEW']); return $job->fresh(); }
        $fields = $extraction->extracted_fields ?? [];
        $payload = ['request_id' => (string) Str::uuid(), 'organization_id' => $job->message->connection->organization_id, 'department' => $fields['department']['value'] ?? null, 'supplier' => $fields['supplier']['value'] ?? null, 'currency' => $fields['currency']['value'] ?? 'BDT', 'total' => $fields['total']['value'] ?? null, 'items' => collect($fields['items']['value'] ?? [])->map(fn ($item) => ['description' => $item['description'] ?? '', 'quantity' => $item['quantity'] ?? 0, 'unit_price' => $item['unit_price'] ?? null])->all()];
        try { $result = $this->analysis->analyze($payload); } catch (\Throwable) { $job->update(['status' => 'RENDER_RETRYABLE']); return $job->fresh(); }
        $job->update(['status' => 'DRAFT_OR_REVIEW', 'completed_at' => now()]);
        AuditEvent::create(['organization_id' => $payload['organization_id'], 'actor_user_id' => null, 'event_type' => 'workflow.render_analyzed', 'auditable_type' => IngestionJob::class, 'auditable_id' => $job->id, 'metadata' => ['trace_id' => $payload['request_id'], 'category' => $result['category'] ?? null], 'occurred_at' => now()]);
        return $job->fresh();
    }
}
