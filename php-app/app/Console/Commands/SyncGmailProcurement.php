<?php

namespace App\Console\Commands;

use App\Jobs\SyncGmailConnectionJob;
use App\Models\GmailConnection;
use Illuminate\Console\Command;

class SyncGmailProcurement extends Command
{
    protected $signature = 'gmail:sync-procurement {--connection=} {--dry-run} {--confirm-historical}';

    protected $description = 'Queue safe label-scoped Gmail procurement synchronization.';

    public function handle(): int
    {
        $connections = GmailConnection::query()->where('status', 'CONNECTED')->when($this->option('connection'), fn ($query, $id) => $query->whereKey($id))->get();
        foreach ($connections as $connection) {
            SyncGmailConnectionJob::dispatch($connection->id, (bool) $this->option('dry-run'), (bool) $this->option('confirm-historical'));
        }
        $this->info("Queued {$connections->count()} Gmail sync job(s).");

        return self::SUCCESS;
    }
}
