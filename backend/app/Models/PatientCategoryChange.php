<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientCategoryChange extends Model
{
    use BelongsToRehab;

    public const UPDATED_AT = null;

    protected $fillable = ['patient_id', 'admission_id', 'from_category', 'to_category', 'source', 'reason', 'changed_by'];

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
