<?php

namespace App\Http\Middleware;

use App\Support\CurrentRehab;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rehab routes: the rehab always comes from the signed-in staff member's own account, never from the URL or body.
 * Suspended rehabs and deactivated staff are signed out immediately.
 */
class SetCurrentRehab
{
    public function __construct(private CurrentRehab $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->is_platform_admin || ! $user->rehab_id) {
            abort(403, 'This area is for rehab staff.');
        }
        $rehab = $user->rehab;
        if (! $user->is_active || ! $rehab || ! $rehab->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            abort(401, $user->is_active && $rehab ? $rehab->blockedMessage() : 'Your access has been suspended. Please contact your administrator.');
        }
        $this->current->set($rehab);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }
}
