<?php

namespace App\Jobs;

use App\Models\IngestionJob;
use App\Services\Workflow\ProcurementWorkflowService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AnalyzeProcurementJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [60, 300];

    public function __construct(public int $ingestionJobId) {}

    public function handle(ProcurementWorkflowService $workflow): void
    {
        $job = IngestionJob::find($this->ingestionJobId);
        if ($job) {
            $workflow->process($job);
        }
    }

    public function failed(\Throwable $exception): void
    {
        $job = IngestionJob::find($this->ingestionJobId);
        if ($job) {
            app(ProcurementWorkflowService::class)->markRetriesExhausted($job);
        }
    }
}
