<?php

namespace App\Models\Concerns;

use App\Models\Rehab;
use App\Support\CurrentRehab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolates a model per rehab:
 *  - every query is filtered to the current rehab (no rehab context => no rows, never "all rows");
 *  - new rows get the current rehab_id automatically and cannot be moved to another rehab.
 * Platform-level code that truly needs cross-rehab counts must call withoutGlobalScope('rehab') explicitly.
 */
trait BelongsToRehab
{
    public static function bootBelongsToRehab(): void
    {
        static::addGlobalScope('rehab', function (Builder $builder) {
            $rehabId = app(CurrentRehab::class)->id();
            $column = $builder->getModel()->qualifyColumn('rehab_id');
            if ($rehabId === null) {
                $builder->whereRaw('1 = 0');
            } else {
                $builder->where($column, $rehabId);
            }
        });

        static::creating(function ($model) {
            $rehabId = app(CurrentRehab::class)->id();
            if ($rehabId === null) {
                throw new \LogicException('Cannot create ' . class_basename($model) . ' without a rehab context.');
            }
            if ($model->rehab_id !== null && (int) $model->rehab_id !== $rehabId) {
                throw new \LogicException('Cross-rehab write blocked for ' . class_basename($model) . '.');
            }
            $model->rehab_id = $rehabId;
        });

        static::updating(function ($model) {
            if ($model->isDirty('rehab_id')) {
                throw new \LogicException('rehab_id cannot be changed.');
            }
        });
    }

    public function rehab(): BelongsTo
    {
        return $this->belongsTo(Rehab::class);
    }
}
