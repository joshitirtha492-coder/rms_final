<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;

class Sequence extends Model
{
    use BelongsToRehab;

    public $timestamps = false;

    protected $fillable = ['name', 'period', 'next_value'];
}
