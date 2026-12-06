<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['organization_id', 'category_id', 'department', 'fiscal_period', 'allocated_amount', 'committed_amount'];

    protected function casts(): array
    {
        return ['allocated_amount' => 'decimal:2', 'committed_amount' => 'decimal:2'];
    }
}
