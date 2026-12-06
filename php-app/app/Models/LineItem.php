<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LineItem extends Model
{
    protected $fillable = ['requisition_id', 'description', 'quantity', 'unit_amount', 'line_total', 'currency', 'source_provenance'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_amount' => 'decimal:2', 'line_total' => 'decimal:2', 'source_provenance' => 'array'];
    }
}
