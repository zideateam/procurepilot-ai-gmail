<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExtractionResult extends Model
{
    protected $fillable = ['gmail_message_id', 'status', 'extracted_fields', 'field_provenance', 'conflicts', 'human_review_required'];

    protected function casts(): array
    {
        return ['extracted_fields' => 'array', 'field_provenance' => 'array', 'conflicts' => 'array', 'human_review_required' => 'boolean'];
    }
}
