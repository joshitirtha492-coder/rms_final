<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\PlatformMailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailSettingsController extends Controller
{
    public function __construct(private PlatformMailService $mail, private AuditLogger $audit) {}

    public function show(): JsonResponse
    {
        return $this->ok($this->mail->publicView());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'smtp_enabled' => ['required', 'boolean'],
            'smtp_provider' => ['required', 'in:brevo,gmail,custom'],
            'smtp_host' => ['required_if:smtp_enabled,true', 'nullable', 'string', 'max:160'],
            'smtp_port' => ['required_if:smtp_enabled,true', 'nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', 'in:tls,ssl,none'],
            'smtp_username' => ['nullable', 'string', 'max:160'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'clear_password' => ['sometimes', 'boolean'],
            'smtp_from_email' => ['required_if:smtp_enabled,true', 'nullable', 'email', 'max:160'],
            'smtp_from_name' => ['nullable', 'string', 'max:120'],
            'alert_email' => ['required_if:smtp_enabled,true', 'nullable', 'email', 'max:160'],
            'monthly_limit' => ['required', 'integer', 'min:1', 'max:10000'],
        ], [
            'smtp_host.required_if' => 'Enter the SMTP host to enable email alerts.',
            'smtp_from_email.required_if' => 'Enter the sender (From) email to enable email alerts.',
            'alert_email.required_if' => 'Enter your Gmail / alert email address to receive 2FA emails.',
        ]);

        $this->mail->save($data);
        $this->audit->log('platform_mail_updated', 'Updated platform free SMTP & alert Gmail settings');

        return $this->ok($this->mail->publicView(), 'Email & alert Gmail settings saved.');
    }

    public function test(Request $request): JsonResponse
    {
        $data = $request->validate(['to' => ['nullable', 'email', 'max:160']]);
        $to = $data['to'] ?? $this->mail->recipientFor($request->user());
        if (! $to) {
            return $this->ok(['sent' => false, 'status' => 'skipped', 'error' => 'Set an alert Gmail address first.'], 'No recipient email configured.');
        }

        $res = $this->mail->sendTest($to);
        $msg = $res['sent']
            ? 'Test email sent to ' . $to . '.'
            : ('Could not send test email: ' . ($res['error'] ?: 'Check your SMTP settings. You can still use manual 2FA fallback.'));

        return $this->ok($res + ['view' => $this->mail->publicView()], $msg);
    }
}
