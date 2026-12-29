<?php

namespace App\Support;

use App\Models\Rehab;

/**
 * Holds the rehab the current request is acting for. Set once by the SetCurrentRehab middleware
 * from the signed-in user's own rehab_id (never from request input), then read by the
 * BelongsToRehab global scope so every query is filtered to that rehab.
 */
class CurrentRehab
{
    private ?Rehab $rehab = null;

    public function set(?Rehab $rehab): void
    {
        $this->rehab = $rehab;
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($rehab?->id);
    }

    public function get(): ?Rehab
    {
        return $this->rehab;
    }

    public function id(): ?int
    {
        return $this->rehab?->id;
    }

    public function check(): bool
    {
        return $this->rehab !== null;
    }

    public function require(): Rehab
    {
        if ($this->rehab === null) {
            abort(403, 'No rehab context for this request.');
        }

        return $this->rehab;
    }

    /** Runs a callback as if the given rehab were current (used by console commands and provisioning). */
    public function runAs(Rehab $rehab, callable $callback): mixed
    {
        $previous = $this->rehab;
        $this->set($rehab);
        try {
            return $callback($rehab);
        } finally {
            $this->set($previous);
        }
    }
}
