<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GmailMessage extends Model
{
    public const TRANSITIONS = [
        'NEW' => ['FETCHED', 'IGNORED', 'FAILED_RETRYABLE', 'FAILED_FINAL'],
        'FETCHED' => ['PARSED', 'FAILED_RETRYABLE', 'FAILED_FINAL'],
        'PARSED' => ['IGNORED', 'EXTRACTION_REVIEW', 'READY_FOR_CHECKS', 'FAILED_RETRYABLE', 'FAILED_FINAL'],
        'EXTRACTION_REVIEW' => ['READY_FOR_CHECKS', 'FAILED_FINAL'],
        'READY_FOR_CHECKS' => ['DRAFT_CREATED', 'FAILED_RETRYABLE', 'FAILED_FINAL'],
        'FAILED_RETRYABLE' => ['FETCHED', 'FAILED_FINAL'],
        'IGNORED' => [], 'DRAFT_CREATED' => [], 'FAILED_FINAL' => [],
    ];

    protected $fillable = ['gmail_connection_id', 'gmail_message_id', 'gmail_thread_id', 'message_id_header', 'gmail_internal_at', 'sender_hash', 'subject', 'content_sha256', 'status', 'attempt_count', 'next_retry_at'];

    protected $attributes = ['status' => 'NEW', 'attempt_count' => 0];

    protected function casts(): array
    {
        return ['gmail_internal_at' => 'datetime', 'next_retry_at' => 'datetime'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GmailConnection::class, 'gmail_connection_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(GmailMessagePart::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AttachmentMetadata::class);
    }

    public function transitionTo(string $next): void
    {
        if (! in_array($next, self::TRANSITIONS[$this->status] ?? [], true)) {
            throw new DomainException("Invalid Gmail message transition: {$this->status} -> {$next}");
        }
        $this->forceFill(['status' => $next])->save();
    }
}
