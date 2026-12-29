<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks normal work until the account is secure: a temporary password must be changed,
 * and admins (platform admin, Rehab Admin) must finish authenticator-app setup.
 */
class EnsureAccountSecured
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->must_change_password) {
            return response()->json(['success' => false, 'code' => 'password_change_required', 'message' => 'Please set a new password before continuing.'], 403);
        }
        if ($user && $user->requiresTwoFactor() && ! $user->hasTwoFactorEnabled()) {
            return response()->json(['success' => false, 'code' => 'two_factor_setup_required', 'message' => 'Administrators must set up two-factor authentication before continuing.'], 403);
        }

        return $next($request);
    }
}
