<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Audit rows written by platform admins (rehab_id may be null or point at the rehab acted on). Not rehab-scoped. */
class PlatformAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $fillable = ['rehab_id', 'user_id', 'action', 'subject_type', 'subject_id', 'description', 'properties', 'ip_address', 'user_agent'];

    protected $casts = ['properties' => 'array', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function rehab(): BelongsTo
    {
        return $this->belongsTo(Rehab::class)->withTrashed();
    }
}
