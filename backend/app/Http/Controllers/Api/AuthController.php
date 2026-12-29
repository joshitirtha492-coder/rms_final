<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\SimpleMail;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\AuthService;
use App\Services\PasswordPolicy;
use App\Services\RehabMailer;
use App\Support\CurrentRehab;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private AuthService $auth) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:160'],
            'password' => ['required', 'string', 'max:128'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $result = $this->auth->attempt($data['email'], $data['password'], (bool) ($data['remember'] ?? false));
        if ($result['two_factor']) {
            return $this->ok(['two_factor' => true], 'Enter the code from your authenticator app.');
        }

        return $this->ok(['two_factor' => false, 'user' => self::profile($request->user())], 'Signed in.');
    }

    public function twoFactor(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->auth->attemptTwoFactor($data['code']);

        return $this->ok(['user' => self::profile($user)], 'Signed in.');
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->ok(null, 'Signed out.');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok(self::profile($request->user()));
    }

    public function forgotPassword(Request $request, RehabMailer $mailer, CurrentRehab $current): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:160']]);
        $key = 'pw-reset:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many requests. Please wait a few minutes.']);
        }
        RateLimiter::hit($key, 900);

        $user = User::query()->with('rehab')->where('email', strtolower($data['email']))->where('is_active', true)->first();
        if ($user) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(['email' => $user->email], ['token' => Hash::make($token), 'created_at' => now()]);
            $url = rtrim(config('app.frontend_url'), '/') . '/reset-password?token=' . $token . '&email=' . urlencode($user->email);
            $mail = new SimpleMail(
                'Reset your password',
                'Password reset request',
                ['Hello ' . $user->name . ',', 'We received a request to reset your password. This link is valid for 60 minutes.', 'If you did not ask for this, you can ignore this email.'],
                'Choose a new password',
                $url,
                $user->rehab?->name,
            );
            if ($user->rehab) {
                $current->runAs($user->rehab, fn () => $mailer->send('password_reset', $user->email, $mail));
            } else {
                $mailer->send('password_reset', $user->email, $mail);
            }
        }

        // Same answer whether or not the email exists, so accounts cannot be discovered.
        return $this->ok(null, 'If that email belongs to an active account, a reset link has been sent. If your rehab has not set up email yet, ask your administrator to reset your password.');
    }

    public function resetPassword(Request $request, AuditLogger $audit, CurrentRehab $current): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ]);
        $row = DB::table('password_reset_tokens')->where('email', strtolower($data['email']))->first();
        if (! $row || now()->subMinutes(60)->gt($row->created_at) || ! Hash::check($data['token'], $row->token)) {
            throw ValidationException::withMessages(['token' => 'This reset link is invalid or has expired. Please request a new one.']);
        }
        $user = User::query()->with('rehab')->where('email', strtolower($data['email']))->firstOrFail();
        $user->forceFill([
            'password' => $data['password'], 'must_change_password' => false,
            'failed_login_attempts' => 0, 'locked_until' => null, 'remember_token' => Str::random(60),
        ])->save();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $log = fn () => $audit->log('password_reset', 'Password reset by email link', $user, [], $user->id);
        $user->rehab ? $current->runAs($user->rehab, $log) : $log();

        return $this->ok(null, 'Your password has been changed. You can sign in now.');
    }

    /** What the browser needs to know about the signed-in person. */
    public static function profile(User $user): array
    {
        $rehab = $user->rehab;
        $permissions = [];
        $roles = [];
        if ($rehab) {
            app(CurrentRehab::class)->set($rehab);
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $permissions = $user->getAllPermissions()->pluck('name')->values()->all();
            $roles = $user->getRoleNames()->values()->all();
        }

        return [
            'id' => $user->id,
            'type' => $user->is_platform_admin ? 'platform' : 'staff',
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'staff_code' => $user->staff_code,
            'designation' => $user->designation,
            'photo_url' => $user->photo_path ? ('/api/staff/' . $user->id . '/photo') : null,
            'locale' => $user->locale,
            'notify_new_patient' => $user->notify_new_patient,
            'roles' => $roles,
            'is_rehab_admin' => in_array(Permissions::REHAB_ADMIN_ROLE, $roles, true),
            'permissions' => $permissions,
            'security' => [
                'must_change_password' => $user->must_change_password,
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'two_factor_required' => $user->requiresTwoFactor(),
                'recovery_codes_left' => count($user->two_factor_recovery_codes ?? []),
                'fixed_code_set' => $user->fixed_otp_hash !== null,
                'authenticator_enabled' => $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null,
            ],
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'rehab' => $rehab ? [
                'id' => $rehab->id,
                'name' => $rehab->name,
                'name_ne' => $rehab->name_ne,
                'code' => $rehab->code,
                'address' => $rehab->address,
                'phone' => $rehab->phone,
                'email' => $rehab->email,
                'logo_url' => $rehab->logo_path ? ('/api/branding/logo') . '?v=' . $rehab->updated_at?->timestamp : null,
                'branding' => \App\Http\Controllers\Api\SettingsController::branding(),
            ] : null,
        ];
    }
}
