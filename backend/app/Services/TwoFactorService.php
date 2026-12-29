<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** TOTP (authenticator app) two-factor authentication with one-time recovery codes. */
class TwoFactorService
{
    public function __construct(private Google2FA $google2fa) {}

    /** Starts setup: stores a new unconfirmed secret and returns the QR code to scan. */
    public function begin(User $user): array
    {
        $secret = $this->google2fa->generateSecretKey(32);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();
        $label = $user->email ?: $user->username ?: $user->name;
        $issuer = config('app.name');
        $uri = $this->google2fa->getQRCodeUrl($issuer, $label, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd())))->writeString($uri);

        return ['secret' => $secret, 'qr_svg' => $svg];
    }

    /** Confirms setup with a code from the app; returns fresh recovery codes (shown once). */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret || ! $this->verifyTotp($user, $code)) {
            return null;
        }
        $codes = collect(range(1, 8))->map(fn () => Str::upper(Str::random(5) . '-' . Str::random(5)))->all();
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $codes),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    /** Accepts either a 6-digit app code or an unused recovery code (which is then consumed). */
    public function verify(User $user, string $code): bool
    {
        $code = trim($code);
        if (preg_match('/^\d{6}$/', $code)) {
            // Permanent code set by the platform owner for this admin.
            if ($user->fixed_otp_hash && \Illuminate\Support\Facades\Hash::check($code, $user->fixed_otp_hash)) {
                return true;
            }

            return $user->two_factor_secret ? $this->verifyTotp($user, $code) : false;
        }
        $hash = hash('sha256', Str::upper($code));
        $codes = $user->two_factor_recovery_codes ?? [];
        $index = array_search($hash, $codes, true);
        if ($index === false) {
            return false;
        }
        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    private function verifyTotp(User $user, string $code): bool
    {
        if (preg_match('/^\d{6}$/', trim($code)) !== 1) {
            return false;
        }
        if (self::devFixedCode() !== null && hash_equals(self::devFixedCode(), trim($code))) {
            return true;
        }

        return $this->google2fa->verifyKey((string) $user->two_factor_secret, trim($code), 1);
    }

    /**
     * DEVELOPMENT ONLY: a fixed 6-digit code (DEV_FIXED_OTP in .env) accepted in place of the authenticator code.
     * Ignored unless the app runs with APP_ENV=local, so it can never work on a deployed server.
     */
    public static function devFixedCode(): ?string
    {
        $code = (string) env('DEV_FIXED_OTP', '');

        return app()->environment('local') && preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }
}
