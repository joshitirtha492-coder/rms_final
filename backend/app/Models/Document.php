<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Document extends Model
{
    use BelongsToRehab;

    public const PATIENT_CATEGORIES = [
        'admission_form' => 'Admission form',
        'medical_report' => 'Medical report',
        'patient_gallery' => 'Patient gallery',
    ];

    public const STAFF_CATEGORIES = [
        'identity' => 'Identity document',
        'certificate' => 'Certificate',
    ];

    protected $fillable = ['category', 'title', 'original_name', 'stored_path', 'mime_type', 'size', 'uploaded_by'];

    protected $hidden = ['stored_path'];

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }
}
