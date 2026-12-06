<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttachmentMetadata extends Model
{
    protected $fillable = ['gmail_message_id', 'gmail_message_part_id', 'filename', 'mime_type', 'byte_size', 'sha256', 'storage_key', 'parse_status'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(GmailMessage::class, 'gmail_message_id');
    }
}
