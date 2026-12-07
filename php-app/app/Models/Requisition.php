<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Requisition extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['organization_id', 'requester_user_id', 'gmail_message_id', 'supplier_id', 'category_id', 'reference', 'department', 'status', 'estimated_total', 'currency', 'human_review_required', 'idempotency_key', 'policy_version'];

    protected function casts(): array
    {
        return ['estimated_total' => 'decimal:2', 'human_review_required' => 'boolean'];
    }

    public function approvalSteps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class);
    }

    public function lineItems(): HasMany
    {
        return $this->hasMany(LineItem::class);
    }
}
