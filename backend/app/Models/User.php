<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Users live in one table: platform admins (is_platform_admin, rehab_id null) and staff (rehab_id set).
 * Email is unique across the whole platform, so the email alone tells login which rehab a person belongs to.
 * Staff queries in rehab screens always go through User::staff(), which filters by the current rehab.
 */
class User extends Authenticatable
{
    use HasRoles, Notifiable, SoftDeletes;

    protected string $guard_name = 'web';

    protected $fillable = [
        'rehab_id', 'is_platform_admin', 'staff_code', 'name', 'username', 'email', 'phone', 'designation', 'joining_date', 'clean_date', 'is_relapsed', 'relapsed_at',
        'province', 'district', 'local_level_code', 'ward_number', 'tole', 'photo_path', 'is_active',
        'password', 'must_change_password', 'locale', 'notify_new_patient', 'created_by',
    ];

    protected $hidden = ['fixed_otp_hash', 
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'notify_new_patient' => 'boolean',
            'joining_date' => 'date:Y-m-d',
            'clean_date' => 'date:Y-m-d',
            'is_relapsed' => 'boolean',
            'relapsed_at' => 'date:Y-m-d',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function rehab(): BelongsTo
    {
        return $this->belongsTo(Rehab::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** Staff of the current rehab only. */
    public static function staff()
    {
        $rehabId = app(\App\Support\CurrentRehab::class)->id();

        return static::query()->where('is_platform_admin', false)
            ->when($rehabId === null, fn ($q) => $q->whereRaw('1 = 0'), fn ($q) => $q->where('rehab_id', $rehabId));
    }

    public function isRehabAdmin(): bool
    {
        return ! $this->is_platform_admin && $this->hasRole(Permissions::REHAB_ADMIN_ROLE);
    }

    /** Admins must use two-factor authentication. */
    public function requiresTwoFactor(): bool
    {
        return $this->is_platform_admin || $this->isRehabAdmin();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return ($this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null) || $this->fixed_otp_hash !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
