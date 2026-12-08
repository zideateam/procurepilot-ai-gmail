<?php

namespace Tests\Feature;

use App\Jobs\SyncGmailConnectionJob;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\Organization;
use App\Models\ProcessingError;
use App\Models\User;
use App\Services\Gmail\GmailApiClient;
use App\Services\Gmail\GmailApiException;
use App\Services\Gmail\GmailSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GmailSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private FakeGmailClient $gmail;

    private GmailConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gmail = new FakeGmailClient;
        $this->app->instance(GmailApiClient::class, $this->gmail);
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'synthetic-access', 'expires_in' => 3600])]);
        $organization = Organization::create(['name' => 'Sync Test', 'slug' => 'sync-test']);
        $owner = User::factory()->create(['organization_id' => $organization->id]);
        $this->connection = GmailConnection::create(['organization_id' => $organization->id, 'owner_user_id' => $owner->id, 'gmail_account_email' => 'owner@example.test', 'refresh_token' => 'synthetic-refresh', 'status' => 'CONNECTED', 'per_run_message_cap' => 10]);
    }

    public function test_exact_label_only_multi_page_sync_is_idempotent(): void
    {
        $this->gmail->pages = [
            '' => ['messages' => [['id' => 'allowed-1'], ['id' => 'unrelated-1']], 'nextPageToken' => 'next'],
            'next' => ['messages' => [['id' => 'allowed-2']], 'nextPageToken' => null],
        ];
        $this->gmail->messages = ['allowed-1' => $this->message('allowed-1', ['LABEL_ALLOWED']), 'unrelated-1' => $this->message('unrelated-1', ['INBOX']), 'allowed-2' => $this->message('allowed-2', ['LABEL_ALLOWED'])];
        $result = app(GmailSyncService::class)->sync($this->connection, false, true);
        $again = app(GmailSyncService::class)->sync($this->connection, false, true);
        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame(3, $result['seen']);
        $this->assertSame(2, $result['imported']);
        $this->assertSame(0, $again['imported']);
        $this->assertSame('LABEL_ALLOWED', $this->connection->fresh()->label_id);
        $this->assertCount(2, GmailMessage::all());
        $this->assertDatabaseCount('ingestion_jobs', 2);
        $this->assertSame(['LABEL_ALLOWED', 'LABEL_ALLOWED', 'LABEL_ALLOWED', 'LABEL_ALLOWED'], array_column($this->gmail->listCalls, 'labelId'));
    }

    public function test_first_sync_is_a_preview_until_historical_import_is_confirmed(): void
    {
        $this->gmail->pages = ['' => ['messages' => [['id' => 'allowed-1']], 'nextPageToken' => null]];
        $this->gmail->messages = ['allowed-1' => $this->message('allowed-1', ['LABEL_ALLOWED'])];
        $preview = app(GmailSyncService::class)->sync($this->connection);
        $this->assertSame('PREVIEWED', $preview['status']);
        $this->assertTrue($preview['dry_run']);
        $this->assertDatabaseCount('gmail_messages', 0);
        $this->assertNotNull($this->connection->fresh()->label_id);
        $this->assertNull($this->connection->fresh()->historical_import_confirmed_at);
    }

    public function test_active_lease_blocks_concurrent_manual_or_scheduled_sync(): void
    {
        $this->connection->forceFill(['sync_lease_token' => '11111111-1111-1111-1111-111111111111', 'sync_lease_expires_at' => now()->addMinute()])->save();
        $result = app(GmailSyncService::class)->sync($this->connection);
        $this->assertSame('ALREADY_RUNNING', $result['status']);
        $this->assertSame([], $this->gmail->listCalls);
    }

    public function test_empty_allowed_label_completes_without_importing_a_message(): void
    {
        $this->gmail->pages = ['' => ['messages' => [], 'nextPageToken' => null]];
        $result = app(GmailSyncService::class)->sync($this->connection, false, true);

        $this->assertSame('COMPLETED', $result['status']);
        $this->assertSame(0, $result['seen']);
        $this->assertDatabaseCount('gmail_messages', 0);
    }

    public function test_quota_failure_is_recorded_as_retryable_without_mailbox_detail(): void
    {
        $this->gmail->throwOnLabels = new GmailApiException('quota exceeded for private account', 429);
        $result = app(GmailSyncService::class)->sync($this->connection, false, true);
        $error = ProcessingError::firstOrFail();
        $this->assertSame('FAILED_RETRYABLE', $result['status']);
        $this->assertTrue($error->retryable);
        $this->assertNull($error->sanitized_detail);
    }

    public function test_gmail_server_failure_is_recorded_as_retryable(): void
    {
        $this->gmail->throwOnLabels = new GmailApiException('temporary Gmail outage', 503);
        $result = app(GmailSyncService::class)->sync($this->connection, false, true);

        $this->assertSame('FAILED_RETRYABLE', $result['status']);
        $this->assertTrue(ProcessingError::firstOrFail()->retryable);
    }

    public function test_missing_refresh_token_needs_reconnect_without_gmail_request(): void
    {
        $this->connection->forceFill(['refresh_token' => null])->save();
        $result = app(GmailSyncService::class)->sync($this->connection);
        $this->assertSame('NEEDS_RECONNECT', $result['status']);
        $this->assertSame('NEEDS_RECONNECT', $this->connection->fresh()->status);
        $this->assertSame([], $this->gmail->listCalls);
    }

    public function test_manual_and_command_paths_enqueue_the_same_job(): void
    {
        Bus::fake();
        $this->actingAs($this->connection->owner)->post(route('gmail.sync-now'))->assertRedirect(route('gmail.settings'));
        Bus::assertDispatched(SyncGmailConnectionJob::class, fn ($job) => $job->connectionId === $this->connection->id);
        Artisan::call('gmail:sync-procurement');
        Bus::assertDispatchedTimes(SyncGmailConnectionJob::class, 2);
    }

    private function message(string $id, array $labels): array
    {
        return ['id' => $id, 'threadId' => 'thread-'.$id, 'labelIds' => $labels, 'internalDate' => '1735689600000', 'payload' => ['headers' => [['name' => 'From', 'value' => 'supplier@example.test'], ['name' => 'Subject', 'value' => 'Synthetic quotation'], ['name' => 'Message-ID', 'value' => '<'.$id.'@example.test>']]]];
    }
}

class FakeGmailClient implements GmailApiClient
{
    public array $pages = [];

    public array $messages = [];

    public array $listCalls = [];

    public ?GmailApiException $throwOnLabels = null;

    public function labels(string $accessToken): array
    {
        if ($this->throwOnLabels) {
            throw $this->throwOnLabels;
        }

        return [['id' => 'INBOX', 'name' => 'INBOX'], ['id' => 'LABEL_ALLOWED', 'name' => 'ProcurePilot/Incoming']];
    }

    public function listMessages(string $accessToken, string $labelId, ?string $pageToken, int $maxResults, ?string $after): array
    {
        $this->listCalls[] = compact('labelId', 'pageToken', 'maxResults', 'after');

        return $this->pages[$pageToken ?? ''] ?? ['messages' => [], 'nextPageToken' => null];
    }

    public function message(string $accessToken, string $messageId): array
    {
        return $this->messages[$messageId];
    }

    public function rawMessage(string $accessToken, string $messageId): array
    {
        return [];
    }

    public function attachment(string $accessToken, string $messageId, string $attachmentId): array
    {
        return [];
    }
}
