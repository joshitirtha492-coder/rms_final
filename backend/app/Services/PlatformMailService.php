<?php

namespace App\Services;

use App\Mail\SimpleMail;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Platform-level free SMTP relay settings (e.g. Brevo 300/day free, Gmail SMTP App Password, or Custom SMTP),
 * alert Gmail address, monthly quota tracking, and 2FA change/OTP notifications.
 */
class PlatformMailService
{
    public const DEFAULTS = [
        'smtp_enabled' => '0',
        'smtp_provider' => 'brevo',
        'smtp_host' => 'smtp-relay.brevo.com',
        'smtp_port' => '587',
        'smtp_encryption' => 'tls',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_from_email' => '',
        'smtp_from_name' => 'Rehabilitation Management System',
        'alert_email' => '',
        'monthly_limit' => '300',
    ];

    public const ENCRYPTED_KEYS = ['smtp_password'];

    public function all(): array
    {
        $rows = DB::table('platform_settings')->get()->keyBy('key');
        $out = self::DEFAULTS;
        foreach ($rows as $key => $row) {
            if (! array_key_exists($key, $out)) {
                continue;
            }
            if ($row->is_encrypted && $row->value !== null && $row->value !== '') {
                try {
                    $out[$key] = Crypt::decryptString($row->value);
                } catch (\Throwable) {
                    $out[$key] = '';
                }
            } else {
                $out[$key] = (string) ($row->value ?? '');
            }
        }

        return $out;
    }

    public function sentThisMonth(): int
    {
        return EmailLog::query()
            ->whereNull('rehab_id')
            ->where('status', 'sent')
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }

    public function publicView(): array
    {
        $s = $this->all();
        $passwordSet = $s['smtp_password'] !== '';
        unset($s['smtp_password']);

        $logs = EmailLog::query()
            ->whereNull('rehab_id')
            ->latest('id')
            ->limit(6)
            ->get(['id', 'type', 'recipient', 'status', 'error', 'created_at']);

        return [
            'smtp_enabled' => $s['smtp_enabled'] === '1',
            'smtp_provider' => $s['smtp_provider'],
            'smtp_host' => $s['smtp_host'],
            'smtp_port' => (int) ($s['smtp_port'] ?: 587),
            'smtp_encryption' => $s['smtp_encryption'] ?: 'tls',
            'smtp_username' => $s['smtp_username'],
            'smtp_password_set' => $passwordSet,
            'smtp_from_email' => $s['smtp_from_email'],
            'smtp_from_name' => $s['smtp_from_name'],
            'alert_email' => $s['alert_email'],
            'monthly_limit' => max(1, (int) ($s['monthly_limit'] ?: 300)),
            'sent_this_month' => $this->sentThisMonth(),
            'recent_logs' => $logs,
        ];
    }

    public function save(array $data): void
    {
        $map = [
            'smtp_enabled' => ($data['smtp_enabled'] ?? false) ? '1' : '0',
            'smtp_provider' => (string) ($data['smtp_provider'] ?? 'brevo'),
            'smtp_host' => trim((string) ($data['smtp_host'] ?? '')),
            'smtp_port' => (string) ((int) ($data['smtp_port'] ?? 587)),
            'smtp_encryption' => (string) ($data['smtp_encryption'] ?? 'tls'),
            'smtp_username' => trim((string) ($data['smtp_username'] ?? '')),
            'smtp_from_email' => trim((string) ($data['smtp_from_email'] ?? '')),
            'smtp_from_name' => trim((string) ($data['smtp_from_name'] ?? 'Rehabilitation Management System')),
            'alert_email' => strtolower(trim((string) ($data['alert_email'] ?? ''))),
            'monthly_limit' => (string) max(1, (int) ($data['monthly_limit'] ?? 300)),
        ];

        if (! empty($data['clear_password'])) {
            $map['smtp_password'] = '';
        } elseif (array_key_exists('smtp_password', $data) && $data['smtp_password'] !== null && $data['smtp_password'] !== '') {
            $map['smtp_password'] = (string) $data['smtp_password'];
        }

        foreach ($map as $key => $value) {
            $encrypted = in_array($key, self::ENCRYPTED_KEYS, true);
            DB::table('platform_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $encrypted && $value !== '' ? Crypt::encryptString($value) : $value,
                    'is_encrypted' => $encrypted,
                    'updated_at' => now(),
                ],
            );
        }
    }

    public function recipientFor(User $user): ?string
    {
        $s = $this->all();
        if ($s['alert_email'] !== '') {
            return $s['alert_email'];
        }

        return $user->email ?: null;
    }

    /** @return array{sent: bool, status: string, error: ?string} */
    public function send(string $type, string $to, Mailable $mailable): array
    {
        $s = $this->all();
        if ($s['smtp_enabled'] !== '1' || $s['smtp_host'] === '' || $s['smtp_from_email'] === '') {
            $msg = 'Platform SMTP is not enabled or configured yet.';
            EmailLog::query()->create(['rehab_id' => null, 'type' => $type, 'recipient' => $to, 'status' => 'skipped', 'error' => $msg]);

            return ['sent' => false, 'status' => 'skipped', 'error' => $msg];
        }

        $limit = max(1, (int) ($s['monthly_limit'] ?: 300));
        if ($this->sentThisMonth() >= $limit) {
            $msg = "Monthly free email limit ({$limit}) reached. Use manual fallback.";
            EmailLog::query()->create(['rehab_id' => null, 'type' => $type, 'recipient' => $to, 'status' => 'skipped', 'error' => $msg]);

            return ['sent' => false, 'status' => 'quota_exceeded', 'error' => $msg];
        }

        try {
            config(['mail.mailers.platform_smtp' => [
                'transport' => 'smtp',
                'host' => $s['smtp_host'],
                'port' => (int) ($s['smtp_port'] ?: 587),
                'encryption' => $s['smtp_encryption'] === 'none' ? null : $s['smtp_encryption'],
                'username' => $s['smtp_username'] !== '' ? $s['smtp_username'] : null,
                'password' => $s['smtp_password'] !== '' ? $s['smtp_password'] : null,
                'timeout' => 15,
            ]]);
            app('mail.manager')->purge('platform_smtp');
            $mailable->from($s['smtp_from_email'], $s['smtp_from_name'] !== '' ? $s['smtp_from_name'] : config('app.name'));
            Mail::mailer('platform_smtp')->to($to)->send($mailable);
            EmailLog::query()->create(['rehab_id' => null, 'type' => $type, 'recipient' => $to, 'status' => 'sent']);

            return ['sent' => true, 'status' => 'sent', 'error' => null];
        } catch (\Throwable $e) {
            report($e);
            $err = mb_substr($e->getMessage(), 0, 500);
            EmailLog::query()->create(['rehab_id' => null, 'type' => $type, 'recipient' => $to, 'status' => 'failed', 'error' => $err]);

            return ['sent' => false, 'status' => 'failed', 'error' => $err];
        }
    }

    public function sendTest(string $to): array
    {
        $mail = new SimpleMail(
            'Test email — Platform SMTP configured',
            'SMTP test successful',
            [
                'This is a test email from your Rehabilitation Management System platform admin account.',
                'Future two-factor verification codes and 2FA change alerts will be delivered to this Gmail address.',
                'Sent at: ' . now()->format('Y-m-d H:i:s'),
            ],
            null,
            null,
            config('app.name'),
        );

        return $this->send('platform_smtp_test', $to, $mail);
    }

    public function send2faOtp(User $user, string $code): array
    {
        $to = $this->recipientFor($user);
        if (! $to) {
            return ['sent' => false, 'status' => 'skipped', 'error' => 'No alert Gmail or account email is set.'];
        }
        $mail = new SimpleMail(
            '2FA change verification code: ' . $code,
            'Verify your 2FA change',
            [
                'Hello ' . $user->name . ',',
                'Use this 6-digit verification code to change your two-factor authentication code:',
                $code,
                'This code expires in 10 minutes. If you did not request this, ignore this email and change your password immediately.',
            ],
            null,
            null,
            config('app.name'),
        );

        return $this->send('2fa_change_otp', $to, $mail);
    }

    public function notify2faChanged(User $user, string $action, string $method): array
    {
        $to = $this->recipientFor($user);
        if (! $to) {
            return ['sent' => false, 'status' => 'skipped', 'error' => 'No alert Gmail or account email is set.'];
        }
        $mail = new SimpleMail(
            'Security alert: 2FA updated',
            'Two-factor authentication changed',
            [
                'Hello ' . $user->name . ',',
                'Action: ' . $action,
                'Verification method: ' . $method,
                'Account: ' . ($user->username ? '@' . $user->username . ' ' : '') . ($user->email ?: ''),
                'IP address: ' . (request()?->ip() ?: 'unknown'),
                'Time: ' . now()->format('Y-m-d H:i:s'),
                'If you did not make this change, sign in immediately and reset your password.',
            ],
            null,
            null,
            config('app.name'),
        );

        return $this->send('2fa_changed_alert', $to, $mail);
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        if ($domain === '') {
            return $email;
        }
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible . '***@' . $domain;
    }
}
