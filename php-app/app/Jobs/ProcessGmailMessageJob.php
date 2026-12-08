<?php

namespace App\Jobs;

use App\Models\GmailMessage;
use App\Models\IngestionJob;
use App\Models\ProcessingError;
use App\Services\Ingestion\GmailMessageProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessGmailMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public array $backoff = [60, 300];

    public function __construct(public int $gmailMessageId) {}

    public function handle(GmailMessageProcessingService $processing): void
    {
        $message = GmailMessage::find($this->gmailMessageId);
        if ($message) {
            $processing->process($message);
        }
    }

    public function failed(\Throwable $exception): void
    {
        $message = GmailMessage::find($this->gmailMessageId);
        if (! $message) {
            return;
        }
        if (in_array($message->status, ['NEW', 'FETCHED', 'FAILED_RETRYABLE'], true)) {
            $message->transitionTo('FAILED_FINAL');
        }
        IngestionJob::where('gmail_message_id', $message->id)->update(['status' => 'NEEDS_REVIEW', 'workflow_stage' => 'NEEDS_REVIEW', 'completed_at' => now()]);
        ProcessingError::create(['gmail_message_id' => $message->id, 'ingestion_job_id' => IngestionJob::where('gmail_message_id', $message->id)->value('id'), 'stage' => 'safe_ingestion', 'error_code' => 'processing_retry_exhausted', 'sanitized_detail' => null, 'retryable' => false, 'occurred_at' => now()]);
    }
}
