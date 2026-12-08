<?php

namespace Tests\Feature;

use App\Jobs\ExtractProcurementEvidenceJob;
use App\Jobs\ProcessGmailMessageJob;
use App\Models\AttachmentMetadata;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\IngestionJob;
use App\Models\Organization;
use App\Models\User;
use App\Services\Gmail\GmailApiClient;
use App\Services\Gmail\GmailSyncService;
use App\Services\Ingestion\GmailMessageProcessingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GmailMessageProcessingPipelineTest extends TestCase
{
    use RefreshDatabase;

    private PipelineGmailClient $gmail;

    private GmailConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'synthetic-access', 'expires_in' => 3600])]);
        $this->gmail = new PipelineGmailClient;
        $this->app->instance(GmailApiClient::class, $this->gmail);
        $organization = Organization::create(['name' => 'Pipeline Test', 'slug' => 'pipeline-test']);
        $owner = User::factory()->create(['organization_id' => $organization->id]);
        $this->connection = GmailConnection::create([
            'organization_id' => $organization->id,
            'owner_user_id' => $owner->id,
            'gmail_account_email' => 'pipeline@example.test',
            'refresh_token' => 'synthetic-refresh',
            'label_id' => 'LABEL_ALLOWED',
            'status' => 'CONNECTED',
        ]);
    }

    public function test_sync_dispatches_processing_only_for_a_new_labelled_message(): void
    {
        $this->gmail->messages = ['new-message' => $this->full('new-message', ['LABEL_ALLOWED'])];
        $this->gmail->pages = ['' => ['messages' => [['id' => 'new-message']], 'nextPageToken' => null]];
        Bus::fake();

        app(GmailSyncService::class)->sync($this->connection, false, true);
        app(GmailSyncService::class)->sync($this->connection, false, true);

        Bus::assertDispatchedTimes(ProcessGmailMessageJob::class, 1);
        $this->assertDatabaseCount('gmail_messages', 1);
        $this->assertDatabaseCount('ingestion_jobs', 1);
    }

    public function test_processing_persists_safe_evidence_and_private_accepted_attachment_then_queues_extraction(): void
    {
        $message = $this->message('processable-message');
        $this->gmail->messages = ['processable-message' => $this->full('processable-message', ['LABEL_ALLOWED'])];
        $this->gmail->raw = ['processable-message' => $this->raw($this->email())];
        Bus::fake();

        app(GmailMessageProcessingService::class)->process($message);

        $this->assertSame('PARSED', $message->fresh()->status);
        $this->assertDatabaseHas('ingestion_jobs', ['gmail_message_id' => $message->id, 'workflow_stage' => 'PARSED']);
        $this->assertDatabaseCount('gmail_message_parts', 2);
        $attachment = AttachmentMetadata::firstOrFail();
        $this->assertSame('ACCEPTED', $attachment->parse_status);
        $this->assertNotNull($attachment->storage_key);
        Storage::disk('local')->assertExists($attachment->storage_key);
        Bus::assertDispatched(ExtractProcurementEvidenceJob::class, fn ($job) => $job->gmailMessageId === $message->id);
    }

    public function test_label_removed_before_processing_stops_without_parser_storage_or_extraction(): void
    {
        $message = $this->message('removed-label-message');
        $this->gmail->messages = ['removed-label-message' => $this->full('removed-label-message', ['INBOX'])];
        Bus::fake();

        app(GmailMessageProcessingService::class)->process($message);

        $this->assertSame('FAILED_FINAL', $message->fresh()->status);
        $this->assertDatabaseCount('gmail_message_parts', 0);
        $this->assertDatabaseCount('attachment_metadata', 0);
        $this->assertDatabaseHas('processing_errors', ['gmail_message_id' => $message->id, 'error_code' => 'label_missing_before_processing']);
        Bus::assertNotDispatched(ExtractProcurementEvidenceJob::class);
    }

    private function message(string $gmailId): GmailMessage
    {
        $message = GmailMessage::create(['gmail_connection_id' => $this->connection->id, 'gmail_message_id' => $gmailId, 'status' => 'NEW']);
        IngestionJob::create(['gmail_message_id' => $message->id, 'idempotency_key' => (string) Str::uuid(), 'status' => 'NEW', 'workflow_stage' => 'GMAIL_FETCHED']);

        return $message;
    }

    /** @param array<int, string> $labels */
    private function full(string $id, array $labels): array
    {
        return ['id' => $id, 'threadId' => 'thread-'.$id, 'labelIds' => $labels, 'payload' => ['headers' => []]];
    }

    private function raw(string $email): array
    {
        return ['raw' => rtrim(strtr(base64_encode($email), '+/', '-_'), '=')];
    }

    private function email(): string
    {
        return "From: supplier@example.test\r\nSubject: Synthetic network equipment\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=boundary\r\n\r\n--boundary\r\nContent-Type: text/plain\r\n\r\nPlease purchase one synthetic network switch.\r\n--boundary\r\nContent-Type: text/plain; name=quote.txt\r\nContent-Disposition: attachment; filename=quote.txt\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode('Synthetic quotation BDT 100000')."\r\n--boundary--\r\n";
    }
}

class PipelineGmailClient implements GmailApiClient
{
    public array $pages = [];

    public array $messages = [];

    public array $raw = [];

    public function labels(string $accessToken): array
    {
        return [['id' => 'LABEL_ALLOWED', 'name' => 'ProcurePilot/Incoming']];
    }

    public function listMessages(string $accessToken, string $labelId, ?string $pageToken, int $maxResults, ?string $after): array
    {
        return $this->pages[$pageToken ?? ''] ?? ['messages' => [], 'nextPageToken' => null];
    }

    public function message(string $accessToken, string $messageId): array
    {
        return $this->messages[$messageId];
    }

    public function rawMessage(string $accessToken, string $messageId): array
    {
        return $this->raw[$messageId] ?? [];
    }

    public function attachment(string $accessToken, string $messageId, string $attachmentId): array
    {
        return [];
    }
}
