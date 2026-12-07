<?php

namespace App\Jobs;

use App\Models\GmailMessage;
use App\Models\IngestionJob;
use App\Models\ProcessingError;
use App\Services\Extraction\ExtractionTransientException;
use App\Services\Extraction\ProcurementExtractionService;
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

    /** @param array<string, mixed> $bundle */
    public function __construct(public int $gmailMessageId, private array $bundle) {}

    public function handle(ProcurementExtractionService $extraction): void
    {
        $message = GmailMessage::find($this->gmailMessageId);
        if (! $message) {
            return;
        }
        try {
            $result = $extraction->extract($message, $this->bundle);
            if ($result->status === 'READY_FOR_CHECKS') {
                $ingestion = IngestionJob::where('gmail_message_id', $message->id)->first();
                if ($ingestion) {
                    AnalyzeProcurementJob::dispatch($ingestion->id)->onQueue('analysis');
                }
            }
        } catch (ExtractionTransientException $exception) {
            throw $exception;
        }
    }

    public function failed(\Throwable $exception): void
    {
        ProcessingError::create(['gmail_message_id' => $this->gmailMessageId, 'stage' => 'openai_extraction', 'error_code' => 'extraction_retry_exhausted', 'sanitized_detail' => null, 'retryable' => false, 'occurred_at' => now()]);
    }
}
