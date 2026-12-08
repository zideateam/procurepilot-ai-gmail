<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GmailMessagePart extends Model
{
    protected $fillable = ['gmail_message_id', 'mime_part_id', 'mime_type', 'charset', 'is_attachment', 'sanitized_text', 'content_sha256', 'source_metadata'];

    protected function casts(): array
    {
        return ['is_attachment' => 'boolean', 'source_metadata' => 'array'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(GmailMessage::class, 'gmail_message_id');
    }
}
