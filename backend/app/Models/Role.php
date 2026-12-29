<?php

namespace App\Models;

use App\Support\CurrentRehab;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A staff role inside one rehab (spatie "team" = rehab; rehab_id is set by spatie from the current team).
 * No global scope here on purpose: spatie caches permission→role links for all rehabs together,
 * so rehab filtering for role screens is done with Role::forCurrentRehab().
 */
class Role extends SpatieRole
{
    public static function forCurrentRehab()
    {
        $id = app(CurrentRehab::class)->id();

        return static::query()->when($id === null, fn ($q) => $q->whereRaw('1 = 0'), fn ($q) => $q->where('rehab_id', $id));
    }
}
