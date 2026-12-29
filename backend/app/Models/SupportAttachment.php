<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;

class SupportAttachment extends Model
{
    use BelongsToRehab;

    public const UPDATED_AT = null;

    protected $fillable = ['message_id', 'original_name', 'stored_path', 'mime_type', 'size'];
    protected $hidden = ['stored_path'];
}
