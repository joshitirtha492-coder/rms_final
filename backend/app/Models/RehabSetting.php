<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;

class RehabSetting extends Model
{
    use BelongsToRehab;

    protected $fillable = ['key', 'value'];
}
