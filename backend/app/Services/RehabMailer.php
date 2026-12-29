<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Support\CurrentRehab;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Sends email for a rehab through that rehab's own SMTP settings (e.g. Gmail app password).
 * Platform mail (no rehab) uses the server's .env mailer. Every attempt is logged; failures never break the request.
 */
class RehabMailer
{
    public function __construct(private CurrentRehab $current, private SettingsService $settings) {}

    public function send(string $type, string $to, Mailable $mailable): bool
    {
        $rehabId = $this->current->id();
        try {
            if ($rehabId !== null) {
                $s = $this->settings->all();
                if ($s['smtp_enabled'] !== '1' || ! $s['smtp_host'] || ! $s['smtp_from_email']) {
                    EmailLog::query()->create(['rehab_id' => $rehabId, 'type' => $type, 'recipient' => $to, 'status' => 'skipped', 'error' => 'Email is not configured for this rehab.']);

                    return false;
                }
                config(['mail.mailers.rehab_smtp' => [
                    'transport' => 'smtp',
                    'host' => $s['smtp_host'],
                    'port' => (int) $s['smtp_port'],
                    'encryption' => $s['smtp_encryption'] === 'none' ? null : $s['smtp_encryption'],
                    'username' => $s['smtp_username'] ?: null,
                    'password' => $s['smtp_password'] ?: null,
                    'timeout' => 15,
                ]]);
                app('mail.manager')->purge('rehab_smtp');
                $mailable->from($s['smtp_from_email'], $s['smtp_from_name'] ?: $this->current->get()->name);
                Mail::mailer('rehab_smtp')->to($to)->send($mailable);
            } else {
                Mail::to($to)->send($mailable);
            }
            EmailLog::query()->create(['rehab_id' => $rehabId, 'type' => $type, 'recipient' => $to, 'status' => 'sent']);

            return true;
        } catch (\Throwable $e) {
            report($e);
            EmailLog::query()->create(['rehab_id' => $rehabId, 'type' => $type, 'recipient' => $to, 'status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            return false;
        }
    }
}
