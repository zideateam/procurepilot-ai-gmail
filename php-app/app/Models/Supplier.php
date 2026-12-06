<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['organization_id', 'name', 'tax_identifier', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
