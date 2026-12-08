<?php

namespace App\Services\Ingestion;

use App\Jobs\ExtractProcurementEvidenceJob;
use App\Models\AttachmentMetadata;
use App\Models\GmailMessage;
use App\Models\GmailMessagePart;
use App\Models\IngestionJob;
use App\Models\ProcessingError;
use App\Services\Gmail\GmailApiClient;
use App\Services\Gmail\GmailApiException;
use App\Services\GoogleOAuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class GmailMessageProcessingService
{
    public function __construct(
        private GmailApiClient $gmail,
        private GoogleOAuthService $oauth,
        private SafeEmailIngestionService $parser,
    ) {}

    public function process(GmailMessage $message): void
    {
        $message->refresh();
        if (! in_array($message->status, ['NEW', 'FAILED_RETRYABLE', 'FETCHED'], true)) {
            return;
        }

        $connection = $message->connection()->firstOrFail();
        try {
            $accessToken = $this->oauth->accessToken($connection);
            $full = $this->gmail->message($accessToken, $message->gmail_message_id);
            if (! $connection->label_id || ! in_array($connection->label_id, $full['labelIds'] ?? [], true)) {
                $this->stopForReview($message, 'label_missing_before_processing');

                return;
            }
            if ($message->fresh()->status !== 'FETCHED') {
                $message->fresh()->transitionTo('FETCHED');
            }
            $raw = $this->decodeRaw($this->gmail->rawMessage($accessToken, $message->gmail_message_id));
            $parsed = $this->parser->parseForStorage($raw, $message->gmail_message_id);
            $this->persistParsedEvidence($message->fresh(), $parsed);
        } catch (ParseRejected $exception) {
            $this->stopForReview($message, $exception->getMessage());
        } catch (AuthorizationException $exception) {
            $this->stopForReview($message, 'needs_reconnect');
        } catch (GmailApiException $exception) {
            if ($exception->retryable()) {
                $this->retryable($message, 'gmail_message_fetch_retryable');
                throw $exception;
            }
            $this->stopForReview($message, 'gmail_message_fetch_failed');
        }
    }

    /** @param array<string, mixed> $response */
    private function decodeRaw(array $response): string
    {
        $encoded = (string) ($response['raw'] ?? '');
        $encoded = strtr($encoded, '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $raw = $encoded === '' ? false : base64_decode($encoded, true);
        if ($raw === false || $raw === '') {
            throw new ParseRejected('invalid_raw_gmail_message');
        }

        return $raw;
    }

    /** @param array{bundle:array<string, mixed>,attachments:array<int, array{content:string,source:array<string, string>}>} $parsed */
    private function persistParsedEvidence(GmailMessage $message, array $parsed): void
    {
        DB::transaction(function () use ($message, $parsed): void {
            $message = GmailMessage::lockForUpdate()->findOrFail($message->id);
            foreach ($parsed['bundle']['evidence'] as $index => $entry) {
                if (! is_array($entry) || ! is_string($entry['text'] ?? null) || ! is_array($entry['source'] ?? null)) {
                    continue;
                }
                $source = $entry['source'];
                $partId = (string) ($source['mime_part'] ?? 'evidence').'#'.($index + 1);
                GmailMessagePart::updateOrCreate(
                    ['gmail_message_id' => $message->id, 'mime_part_id' => $partId],
                    [
                        'mime_type' => (string) ($entry['kind'] ?? 'safe_text'),
                        'is_attachment' => isset($source['filename']),
                        'sanitized_text' => $entry['text'],
                        'content_sha256' => hash('sha256', $entry['text']),
                        'source_metadata' => $source + ['kind' => (string) ($entry['kind'] ?? 'safe_text')],
                    ],
                );
            }
            foreach ($parsed['attachments'] as $attachment) {
                $source = $attachment['source'];
                $hash = $source['sha256'];
                $key = 'gmail/'.($message->connection->organization_id).'/'.$message->id.'/'.$hash.'-'.$source['filename'];
                if (! Storage::disk('local')->put($key, $attachment['content'])) {
                    throw new ParseRejected('private_attachment_storage_failure');
                }
                AttachmentMetadata::updateOrCreate(
                    ['gmail_message_id' => $message->id, 'sha256' => $hash],
                    [
                        'filename' => $source['filename'],
                        'mime_type' => $source['mime_type'] ?? 'application/octet-stream',
                        'byte_size' => (int) ($source['byte_size'] ?? strlen($attachment['content'])),
                        'storage_key' => $key,
                        'parse_status' => 'ACCEPTED',
                    ],
                );
            }
            foreach ($parsed['bundle']['rejections'] as $rejection) {
                $source = $rejection['source'] ?? [];
                if (! is_array($source) || ! isset($source['filename'], $source['sha256'])) {
                    continue;
                }
                AttachmentMetadata::updateOrCreate(
                    ['gmail_message_id' => $message->id, 'sha256' => (string) $source['sha256']],
                    [
                        'filename' => (string) $source['filename'],
                        'mime_type' => (string) ($source['mime_type'] ?? 'application/octet-stream'),
                        'byte_size' => (int) ($source['byte_size'] ?? 0),
                        'storage_key' => null,
                        'parse_status' => 'REJECTED:'.(string) ($rejection['code'] ?? 'unknown'),
                    ],
                );
            }
            if ($message->status === 'FETCHED') {
                $message->transitionTo('PARSED');
            }
            IngestionJob::where('gmail_message_id', $message->id)->update(['status' => 'PARSED', 'workflow_stage' => 'PARSED']);
            ExtractProcurementEvidenceJob::dispatch($message->id)->afterCommit();
        });
    }

    private function retryable(GmailMessage $message, string $code): void
    {
        $message = $message->fresh();
        if ($message && in_array($message->status, ['NEW', 'FETCHED'], true)) {
            $message->transitionTo('FAILED_RETRYABLE');
        }
        $this->error($message, $code, true);
    }

    private function stopForReview(GmailMessage $message, string $code): void
    {
        $message = $message->fresh();
        if ($message && in_array($message->status, ['NEW', 'FETCHED', 'FAILED_RETRYABLE'], true)) {
            $message->transitionTo('FAILED_FINAL');
        }
        IngestionJob::where('gmail_message_id', $message?->id)->update(['status' => 'NEEDS_REVIEW', 'workflow_stage' => 'NEEDS_REVIEW', 'completed_at' => now()]);
        $this->error($message, $code, false);
    }

    private function error(?GmailMessage $message, string $code, bool $retryable): void
    {
        ProcessingError::create(['gmail_message_id' => $message?->id, 'ingestion_job_id' => IngestionJob::where('gmail_message_id', $message?->id)->value('id'), 'stage' => 'safe_ingestion', 'error_code' => $code, 'sanitized_detail' => null, 'retryable' => $retryable, 'occurred_at' => now()]);
    }
}
