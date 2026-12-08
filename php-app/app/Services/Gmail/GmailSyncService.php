<?php

namespace App\Services\Gmail;

use App\Jobs\ProcessGmailMessageJob;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\GmailSyncRun;
use App\Models\IngestionJob;
use App\Models\ProcessingError;
use App\Services\GoogleOAuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class GmailSyncService
{
    public function __construct(private GmailApiClient $gmail, private GoogleOAuthService $oauth) {}

    /** @return array{status:string,seen:int,imported:int,dry_run:bool} */
    public function sync(GmailConnection $connection, bool $dryRun = false, bool $confirmHistorical = false): array
    {
        $lease = $this->acquireLease($connection);
        if ($lease === null) {
            return ['status' => 'ALREADY_RUNNING', 'seen' => 0, 'imported' => 0, 'dry_run' => $dryRun];
        }

        $run = GmailSyncRun::create([
            'gmail_connection_id' => $connection->id, 'lease_token' => $lease,
            'cursor_before' => $connection->sync_cursor, 'status' => 'RUNNING', 'started_at' => now(),
        ]);
        $seen = 0;
        $imported = 0;
        try {
            $accessToken = $this->oauth->accessToken($connection->fresh());
            $labelId = $this->resolveAllowedLabel($connection->fresh(), $accessToken);
            $firstSync = empty($connection->fresh()->sync_cursor);
            if ($firstSync && ! $confirmHistorical) {
                $dryRun = true;
            }
            if ($firstSync && $confirmHistorical) {
                $connection->forceFill(['historical_import_confirmed_at' => now()])->save();
            }

            $cap = max(1, min((int) $connection->per_run_message_cap, 500));
            $after = $firstSync ? now()->subDays((int) $connection->first_sync_window_days)->format('Y/m/d') : null;
            $pageToken = null;
            do {
                $page = $this->gmail->listMessages($accessToken, $labelId, $pageToken, $cap - $seen, $after);
                foreach ($page['messages'] as $candidate) {
                    if ($seen >= $cap) {
                        break 2;
                    }
                    $seen++;
                    $full = $this->gmail->message($accessToken, $candidate['id']);
                    if (! in_array($labelId, $full['labelIds'] ?? [], true)) {
                        continue;
                    }
                    if (! $dryRun) {
                        $imported += $this->recordMessage($connection, $full) ? 1 : 0;
                    }
                }
                $pageToken = $page['nextPageToken'] ?? null;
            } while ($pageToken !== null && $seen < $cap);

            if (! $dryRun) {
                $connection->forceFill(['sync_cursor' => now()->toIso8601String()])->save();
            }
            $run->forceFill(['status' => $dryRun ? 'PREVIEWED' : 'COMPLETED', 'messages_seen' => $seen, 'messages_imported' => $imported, 'cursor_after' => $dryRun ? $connection->sync_cursor : now()->toIso8601String(), 'finished_at' => now()])->save();

            return ['status' => $run->status, 'seen' => $seen, 'imported' => $imported, 'dry_run' => $dryRun];
        } catch (AuthorizationException $exception) {
            $run->forceFill(['status' => 'NEEDS_RECONNECT', 'finished_at' => now()])->save();
            $this->error(null, 'oauth', 'needs_reconnect', false);

            return ['status' => 'NEEDS_RECONNECT', 'seen' => $seen, 'imported' => $imported, 'dry_run' => $dryRun];
        } catch (Throwable $exception) {
            $retryable = $exception instanceof GmailApiException && $exception->retryable();
            $run->forceFill(['status' => $retryable ? 'FAILED_RETRYABLE' : 'FAILED_FINAL', 'finished_at' => now()])->save();
            $this->error(null, 'gmail_sync', $retryable ? 'gmail_temporary_failure' : 'gmail_sync_failure', $retryable);

            return ['status' => $run->status, 'seen' => $seen, 'imported' => $imported, 'dry_run' => $dryRun];
        } finally {
            GmailConnection::whereKey($connection->id)->where('sync_lease_token', $lease)->update(['sync_lease_token' => null, 'sync_lease_expires_at' => null]);
        }
    }

    private function resolveAllowedLabel(GmailConnection $connection, string $accessToken): string
    {
        $label = collect($this->gmail->labels($accessToken))->firstWhere('name', $connection->label_name);
        if (! $label || empty($label['id'])) {
            throw new GmailApiException('The required Gmail label is missing.', 404);
        }
        $connection->forceFill(['label_id' => $label['id']])->save();

        return $label['id'];
    }

    private function recordMessage(GmailConnection $connection, array $full): bool
    {
        return DB::transaction(function () use ($connection, $full): bool {
            $headers = collect(data_get($full, 'payload.headers', []))->mapWithKeys(fn ($header) => [strtolower($header['name'] ?? '') => $header['value'] ?? '']);
            $message = GmailMessage::firstOrCreate(
                ['gmail_connection_id' => $connection->id, 'gmail_message_id' => $full['id']],
                ['gmail_thread_id' => $full['threadId'] ?? null, 'message_id_header' => $headers->get('message-id'), 'gmail_internal_at' => isset($full['internalDate']) ? now()->setTimestamp((int) floor(((int) $full['internalDate']) / 1000)) : null, 'sender_hash' => $headers->has('from') ? hash('sha256', $headers->get('from')) : null, 'subject' => Str::limit((string) $headers->get('subject'), 500, ''), 'content_sha256' => hash('sha256', (string) ($full['id'] ?? ''))]
            );
            IngestionJob::firstOrCreate(['gmail_message_id' => $message->id], ['idempotency_key' => (string) Str::uuid(), 'status' => 'NEW', 'workflow_stage' => 'GMAIL_FETCHED']);
            if ($message->wasRecentlyCreated) {
                ProcessGmailMessageJob::dispatch($message->id)->afterCommit();
            }

            return $message->wasRecentlyCreated;
        });
    }

    private function acquireLease(GmailConnection $connection): ?string
    {
        $token = (string) Str::uuid();
        $claimed = GmailConnection::whereKey($connection->id)->where(fn ($query) => $query->whereNull('sync_lease_expires_at')->orWhere('sync_lease_expires_at', '<', now()))->update(['sync_lease_token' => $token, 'sync_lease_expires_at' => now()->addMinutes(10)]);

        return $claimed === 1 ? $token : null;
    }

    private function error(?GmailMessage $message, string $stage, string $code, bool $retryable): void
    {
        ProcessingError::create(['gmail_message_id' => $message?->id, 'stage' => $stage, 'error_code' => $code, 'sanitized_detail' => null, 'retryable' => $retryable, 'occurred_at' => now()]);
    }
}
