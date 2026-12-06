<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GmailConnection extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['organization_id', 'owner_user_id', 'gmail_account_email', 'label_id', 'label_name', 'refresh_token', 'token_expires_at', 'sync_cursor', 'sync_lease_token', 'sync_lease_expires_at', 'status'];

    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted', 'token_expires_at' => 'datetime', 'sync_lease_expires_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(GmailMessage::class);
    }
}
