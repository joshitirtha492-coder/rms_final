<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\PasswordPolicy;
use App\Services\PlatformMailService;
use App\Services\RehabMailer;
use App\Services\TwoFactorService;
use App\Support\CurrentRehab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The signed-in person's own account: profile, username/email, password, and two-factor setup. */
class ProfileController extends Controller
{
    public function __construct(
        private AuditLogger $audit,
        private CurrentRehab $current,
        private PlatformMailService $platformMail,
        private RehabMailer $rehabMailer,
    ) {}

    private function withContext(Request $request, callable $fn): mixed
    {
        $rehab = $request->user()->rehab;

        return $rehab ? $this->current->runAs($rehab, $fn) : $fn();
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'username' => ['nullable', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'locale' => ['required', 'in:en,ne'],
            'notify_new_patient' => ['sometimes', 'boolean'],
        ], [
            'username.regex' => 'Username may contain only letters, numbers, dots, underscores, or hyphens.',
            'username.unique' => 'That username is already used by another account.',
            'email.unique' => 'That email is already used by another account.',
        ]);
        $data['username'] = ! empty($data['username']) ? strtolower(trim($data['username'])) : null;
        $data['email'] = ! empty($data['email']) ? strtolower(trim($data['email'])) : null;
        if ($data['username'] === null && $data['email'] === null) {
            throw ValidationException::withMessages(['username' => 'Keep at least a username or an email so you can sign in.']);
        }
        $user->fill($data)->save();
        $this->withContext($request, fn () => $this->audit->log('profile_updated', 'Updated own profile', $user, $this->audit->changes($user)));

        return $this->ok(AuthController::profile($user->fresh()), 'Profile saved.');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule(), 'different:current_password'],
        ]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is not correct.']);
        }
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $this->withContext($request, fn () => $this->audit->log('password_changed', 'Changed own password', $user));

        return $this->ok(AuthController::profile($user->fresh()), 'Password changed. Other devices have been signed out.');
    }

    public function twoFactorBegin(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['code' => 'Two-factor authentication is already on.']);
        }

        return $this->ok($twoFactor->begin($user), 'Scan the QR code with your authenticator app.');
    }

    public function twoFactorConfirm(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        $codes = $twoFactor->confirm($user, $data['code']);
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code did not match. Make sure your phone time is correct and try again.']);
        }
        $this->withContext($request, fn () => $this->audit->log('2fa_enabled', 'Turned on two-factor authentication', $user));
        if ($user->is_platform_admin) {
            $this->platformMail->notify2faChanged($user, 'Enabled authenticator app 2FA', 'Authenticator QR setup');
        }

        return $this->ok(['recovery_codes' => $codes, 'user' => AuthController::profile($user->fresh())], 'Two-factor authentication is on. Save your recovery codes.');
    }

    /** Send a 6-digit verification code to the configured alert Gmail (for changing permanent 2FA code). */
    public function fixedOtpSendCode(Request $request): JsonResponse
    {
        $user = $request->user();
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        if ($user->is_platform_admin) {
            $res = $this->platformMail->send2faOtp($user, $otp);
            $to = $this->platformMail->recipientFor($user);
        } else {
            $to = $user->email ?: null;
            if (! $to) {
                $res = ['sent' => false, 'status' => 'skipped', 'error' => 'No email address is set on your account.'];
            } else {
                $sent = $this->withContext($request, fn () => $this->rehabMailer->send(
                    '2fa_change_otp',
                    $to,
                    new \App\Mail\SimpleMail('2FA change verification code: ' . $otp, 'Verify your 2FA change', ['Use this 6-digit code to update your permanent 2FA code:', $otp, 'Expires in 10 minutes.']),
                ));
                $res = ['sent' => (bool) $sent, 'status' => $sent ? 'sent' : 'failed', 'error' => $sent ? null : 'Could not send email. Check rehab SMTP or use manual fallback.'];
            }
        }

        if ($res['sent']) {
            $request->session()->put('2fa_change_otp', [
                'hash' => Hash::make($otp),
                'expires_at' => now()->addMinutes(10)->timestamp,
                'user_id' => $user->id,
            ]);

            return $this->ok([
                'sent' => true,
                'recipient' => $to ? PlatformMailService::maskEmail($to) : null,
            ], 'Verification code sent to ' . ($to ? PlatformMailService::maskEmail($to) : 'your Gmail') . '.');
        }

        return $this->ok([
            'sent' => false,
            'status' => $res['status'],
            'error' => $res['error'],
        ], 'Email could not be sent. You can switch to Manual (password) mode to update 2FA.');
    }

    /**
     * Set or change your own permanent 6-digit sign-in code.
     * Supports either Gmail OTP verification (`mode = email_otp`) or manual password fallback (`mode = manual`).
     */
    public function fixedOtp(Request $request): JsonResponse
    {
        $mode = $request->input('mode', 'manual');
        $rules = [
            'mode' => ['sometimes', 'in:manual,email_otp'],
            'code' => ['required', 'digits:6', 'confirmed'],
        ];
        if ($mode === 'email_otp') {
            $rules['email_otp'] = ['required', 'digits:6'];
        } else {
            $rules['password'] = ['required', 'string'];
        }
        $data = $request->validate($rules, [
            'code.digits' => 'The code must be exactly 6 digits.',
            'code.confirmed' => 'The two codes do not match.',
            'email_otp.digits' => 'Enter the 6-digit verification code sent to Gmail.',
        ]);

        $user = $request->user();
        if ($mode === 'email_otp') {
            $saved = $request->session()->get('2fa_change_otp');
            if (! $saved || ($saved['user_id'] ?? null) !== $user->id || now()->timestamp > ($saved['expires_at'] ?? 0)) {
                throw ValidationException::withMessages(['email_otp' => 'Verification code expired. Send a new code or use manual fallback.']);
            }
            if (! Hash::check($data['email_otp'], $saved['hash'])) {
                throw ValidationException::withMessages(['email_otp' => 'That Gmail verification code does not match.']);
            }
            $request->session()->forget('2fa_change_otp');
            $method = 'Gmail OTP verification';
        } else {
            if (! Hash::check($data['password'], $user->password)) {
                throw ValidationException::withMessages(['password' => 'Your password is not correct.']);
            }
            $method = 'Manual fallback (current password)';
        }

        if (in_array($data['code'], ['000000', '111111', '123456', '654321', '123123', '222222', '999999'], true)) {
            throw ValidationException::withMessages(['code' => 'Choose a code that is harder to guess.']);
        }
        $user->forceFill(['fixed_otp_hash' => Hash::make($data['code'])])->save();
        $this->withContext($request, fn () => $this->audit->log('own_fixed_otp_set', 'Updated permanent 2FA code (' . $method . ')', $user));

        $mailResult = null;
        if ($user->is_platform_admin) {
            $mailResult = $this->platformMail->notify2faChanged($user, 'Permanent 6-digit 2FA code updated', $method);
        }

        $extra = ($mailResult && $mailResult['sent']) ? ' A security alert email was sent to your Gmail.' : '';

        return $this->ok([
            'email_notified' => (bool) ($mailResult['sent'] ?? false),
            'email_status' => $mailResult['status'] ?? null,
        ], 'Your permanent 2FA code is saved.' . $extra);
    }

    public function twoFactorDisable(Request $request, TwoFactorService $twoFactor): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Your password is not correct.']);
        }
        if ($user->requiresTwoFactor()) {
            throw ValidationException::withMessages(['password' => 'Administrators cannot turn off two-factor authentication.']);
        }
        $twoFactor->disable($user);
        $this->withContext($request, fn () => $this->audit->log('2fa_disabled', 'Turned off two-factor authentication', $user));

        return $this->ok(AuthController::profile($user->fresh()), 'Two-factor authentication is off.');
    }
}
