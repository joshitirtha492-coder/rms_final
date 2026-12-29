<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportMessage extends Model
{
    use BelongsToRehab;

    public const UPDATED_AT = null;

    protected $fillable = ['ticket_id', 'user_id', 'is_platform', 'body', 'idempotency_key'];
    protected $hidden = ['idempotency_key'];
    protected $casts = ['is_platform' => 'boolean'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class, 'message_id');
    }
}
