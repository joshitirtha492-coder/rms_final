<?php

namespace App\Services;

use App\Models\User;
use App\Support\CurrentRehab;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Login with account lockout (5 wrong passwords => locked 15 minutes), per-IP throttling,
 * suspended-rehab blocking and a second step for users with two-factor enabled.
 */
class AuthService
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;
    private static ?string $dummyHash = null;
    private const GENERIC = 'These credentials do not match our records.';

    public function __construct(private AuditLogger $audit, private TwoFactorService $twoFactor, private CurrentRehab $current) {}

    /** @return array{two_factor: bool} */
    public function attempt(string $email, string $password, bool $remember): array
    {
        $request = request();
        $ipKey = 'login-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 30)) {
            throw ValidationException::withMessages(['email' => 'Too many login attempts from this network. Try again in ' . ceil(RateLimiter::availableIn($ipKey) / 60) . ' minute(s).']);
        }
        RateLimiter::hit($ipKey, 600);

        $id = strtolower(trim($email));
        $user = User::query()->with('rehab')
          ->where(fn ($q) => $q
    ->whereRaw('LOWER(email) = ?', [$id])
    ->orWhereRaw('LOWER(staff_code) = ?', [$id])
)
            ->first();
        if (! $user) {
            Hash::check($password, self::$dummyHash ??= Hash::make('timing-equaliser')); // equalise timing
            throw ValidationException::withMessages(['email' => self::GENERIC]);
        }
        if ($user->isLocked()) {
            throw ValidationException::withMessages(['email' => 'This account is locked after too many wrong passwords. Try again in ' . max(1, now()->diffInMinutes($user->locked_until, false) + 1) . ' minute(s) or ask your administrator.']);
        }
        if (! Hash::check($password, $user->password)) {
            $this->registerFailure($user);
            throw ValidationException::withMessages(['email' => self::GENERIC]);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'This account has been deactivated. Contact your administrator.']);
        }
        if (! $user->is_platform_admin && (! $user->rehab || ! $user->rehab->isActive())) {
            throw ValidationException::withMessages(['email' => $user->rehab?->blockedMessage() ?? 'Access for this rehab is currently suspended. Contact the platform administrator.']);
        }

        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();

        if ($user->hasTwoFactorEnabled()) {
            session()->put('2fa.user_id', $user->id);
            session()->put('2fa.remember', $remember);
            session()->put('2fa.attempts', 0);

            return ['two_factor' => true];
        }

        $this->completeLogin($user, $remember);

        return ['two_factor' => false];
    }

    public function attemptTwoFactor(string $code): User
    {
        $userId = session('2fa.user_id');
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user) {
            throw ValidationException::withMessages(['code' => 'Your login session expired. Please sign in again.']);
        }
        $attempts = (int) session('2fa.attempts', 0) + 1;
        session()->put('2fa.attempts', $attempts);
        if ($attempts > 5) {
            session()->forget(['2fa.user_id', '2fa.remember', '2fa.attempts']);
            $this->registerFailure($user);
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Please sign in again.']);
        }
        if (! $this->twoFactor->verify($user, $code)) {
            throw ValidationException::withMessages(['code' => 'The code is not valid. Check your authenticator app and try again.']);
        }
        $remember = (bool) session('2fa.remember', false);
        session()->forget(['2fa.user_id', '2fa.remember', '2fa.attempts']);
        $this->completeLogin($user, $remember);

        return $user;
    }

    private function completeLogin(User $user, bool $remember): void
    {
        Auth::guard('web')->login($user, $remember);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->save();
        $this->asUser($user, fn () => $this->audit->log('login', 'Signed in', $user, [], $user->id));
    }

    private function registerFailure(User $user): void
    {
        $attempts = $user->failed_login_attempts + 1;
        $data = ['failed_login_attempts' => $attempts];
        if ($attempts >= self::MAX_ATTEMPTS) {
            $data = ['failed_login_attempts' => 0, 'locked_until' => now()->addMinutes(self::LOCK_MINUTES)];
        }
        $user->forceFill($data)->save();
        $this->asUser($user, fn () => $this->audit->log(
            isset($data['locked_until']) ? 'account_locked' : 'login_failed',
            isset($data['locked_until']) ? 'Account locked after repeated wrong passwords' : 'Wrong password entered',
            $user, [], $user->id
        ));
    }

    /** Writes audit rows into the user's own rehab log (or the platform log for platform admins). */
    private function asUser(User $user, callable $fn): void
    {
        if ($user->rehab) {
            $this->current->runAs($user->rehab, $fn);
        } else {
            $fn();
        }
    }
}
