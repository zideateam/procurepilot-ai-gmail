<?php

namespace App\Jobs;

use App\Models\GmailMessage;
use App\Models\IngestionJob;
use App\Models\ProcessingError;
use App\Services\Extraction\ExtractionTransientException;
use App\Services\Extraction\ProcurementExtractionService;
use App\Services\Ingestion\StoredEvidenceBundleFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExtractProcurementEvidenceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 45;

    public array $backoff = [60, 300];

    public function __construct(public int $gmailMessageId) {}

    public function handle(ProcurementExtractionService $extraction, StoredEvidenceBundleFactory $bundles): void
    {
        $message = GmailMessage::find($this->gmailMessageId);
        if (! $message) {
            return;
        }
        try {
            $result = $extraction->extract($message, $bundles->make($message));
            $ingestion = IngestionJob::where('gmail_message_id', $message->id)->first();
            if ($result->status === 'IGNORED') {
                $message->transitionTo('IGNORED');
                $ingestion?->update(['status' => 'IGNORED', 'workflow_stage' => 'IGNORED', 'completed_at' => now()]);

                return;
            }
            if ($result->status !== 'READY_FOR_CHECKS') {
                $message->transitionTo('EXTRACTION_REVIEW');
                $ingestion?->update(['status' => 'NEEDS_REVIEW', 'workflow_stage' => 'NEEDS_REVIEW', 'completed_at' => now()]);

                return;
            }
            $message->transitionTo('READY_FOR_CHECKS');
            $ingestion?->update(['status' => 'READY_FOR_CHECKS', 'workflow_stage' => 'READY_FOR_CHECKS']);
            if ($result->status === 'READY_FOR_CHECKS') {
                if ($ingestion) {
                    AnalyzeProcurementJob::dispatch($ingestion->id)->onQueue('analysis');
                }
            }
        } catch (ExtractionTransientException $exception) {
            throw $exception;
        } catch (\Throwable) {
            $message->transitionTo('EXTRACTION_REVIEW');
            IngestionJob::where('gmail_message_id', $message->id)->update(['status' => 'NEEDS_REVIEW', 'workflow_stage' => 'NEEDS_REVIEW', 'completed_at' => now()]);
            ProcessingError::create(['gmail_message_id' => $message->id, 'ingestion_job_id' => IngestionJob::where('gmail_message_id', $message->id)->value('id'), 'stage' => 'openai_extraction', 'error_code' => 'stored_evidence_invalid', 'sanitized_detail' => null, 'retryable' => false, 'occurred_at' => now()]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        ProcessingError::create(['gmail_message_id' => $this->gmailMessageId, 'stage' => 'openai_extraction', 'error_code' => 'extraction_retry_exhausted', 'sanitized_detail' => null, 'retryable' => false, 'occurred_at' => now()]);
    }
}
