<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcessingError extends Model
{
    protected $fillable = ['gmail_message_id', 'ingestion_job_id', 'stage', 'error_code', 'sanitized_detail', 'retryable', 'occurred_at'];

    protected function casts(): array
    {
        return ['retryable' => 'boolean', 'occurred_at' => 'datetime'];
    }
}
