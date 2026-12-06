<?php

namespace App\Jobs;

use App\Models\GmailConnection;
use App\Services\Gmail\GmailSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncGmailConnectionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $connectionId, public bool $dryRun = false, public bool $confirmHistorical = false)
    {
    }

    public function handle(GmailSyncService $sync): void
    {
        $connection = GmailConnection::find($this->connectionId);
        if ($connection) {
            $sync->sync($connection, $this->dryRun, $this->confirmHistorical);
        }
    }
}
