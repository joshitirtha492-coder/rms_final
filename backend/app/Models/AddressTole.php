<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;

class AddressTole extends Model
{
    use BelongsToRehab;

    protected $fillable = ['local_level_code', 'ward_number', 'name'];
}
