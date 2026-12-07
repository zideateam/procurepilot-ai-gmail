<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IngestionJob extends Model
{
    protected $fillable = [
        'gmail_message_id',
        'idempotency_key',
        'status',
        'workflow_stage',
        'attempt_count',
        'leased_until',
        'completed_at',
    ];

    protected function casts(): array
    {
        return ['leased_until' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(GmailMessage::class, 'gmail_message_id');
    }
}
