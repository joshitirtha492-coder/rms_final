<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\SimpleMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStore;
use App\Services\RehabMailer;
use App\Services\SettingsService;
use App\Support\CurrentRehab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** System Settings for one rehab: numbering, registration options, Gmail SMTP, branding (logo, watermark, language). */
class SettingsController extends Controller
{
    public function __construct(private SettingsService $settings, private AuditLogger $audit, private CurrentRehab $current, private FileStore $files) {}

    public function show(): JsonResponse
    {
        $s = $this->settings->publicView();
        unset($s['watermark_path']);
        $rehab = $this->current->require();

        return $this->ok([
            'settings' => $s,
            'rehab' => ['name' => $rehab->name, 'name_ne' => $rehab->name_ne, 'code' => $rehab->code],
            'branding' => self::branding(),
            'active_staff_count' => User::staff()->where('is_active', true)->count(),
            'notified_staff_count' => User::staff()->where('is_active', true)->where('notify_new_patient', true)->count(),
            'email_logs' => EmailLog::query()->where('rehab_id', $rehab->id)->latest('created_at')->limit(20)->get(['id', 'type', 'recipient', 'status', 'error', 'created_at']),
        ]);
    }

    /** Sends a test email to the signed-in admin using the SAVED email settings, and reports the exact error if it fails. */
    public function testEmail(Request $request, RehabMailer $mailer): JsonResponse
    {
        $to = $request->user()->email;
        $rehab = $this->current->require();
        $ok = $mailer->send('smtp_test', $to, new SimpleMail(
            'Test email from ' . $rehab->name,
            'Email is working',
            ['This is a test from the Rehabilitation Management System.', 'If you can read this, password reset and notification emails will reach your staff.'],
            null, null, $rehab->name,
        ));
        $this->audit->log('smtp_tested', 'Sent a test email (' . ($ok ? 'ok' : 'failed') . ')');
        if ($ok) {
            return $this->ok(['to' => $to], 'Test email sent to ' . $to . '. Check the inbox (and spam folder).');
        }
        $last = EmailLog::query()->where('type', 'smtp_test')->latest('id')->first();

        return $this->fail('Test email failed: ' . mb_substr((string) ($last?->error ?? 'unknown error'), 0, 300));
    }

    public function updateGeneral(Request $request): JsonResponse
    {
        $data = $request->validate([
            'staff_id_prefix' => ['required', 'regex:/^[A-Za-z0-9]{1,6}$/'],
            'staff_id_start' => ['required', 'integer', 'min:1', 'max:999999'],
            'patient_code_start' => ['required', 'integer', 'min:100000', 'max:999999'],
            'referral_sources' => ['nullable', 'string', 'max:3000'],
            'smtp_enabled' => ['required', 'boolean'],
            'smtp_host' => ['required_if:smtp_enabled,true', 'nullable', 'string', 'max:160'],
            'smtp_port' => ['required_if:smtp_enabled,true', 'nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'smtp_username' => ['nullable', 'string', 'max:160'],
            'smtp_password' => ['nullable', 'string', 'max:200'],
            'smtp_from_email' => ['required_if:smtp_enabled,true', 'nullable', 'email', 'max:160'],
            'smtp_from_name' => ['nullable', 'string', 'max:160'],
        ], [
            'staff_id_prefix.regex' => 'Use 1–6 letters or numbers (for example ST).',
            'patient_code_start.min' => 'The starting patient code must be six digits.', 'patient_code_start.max' => 'The starting patient code must be six digits.',
            'smtp_host.required_if' => 'Enter the SMTP host to turn on email.', 'smtp_from_email.required_if' => 'Enter the From email to turn on email.',
        ]);
        $data['staff_id_prefix'] = strtoupper($data['staff_id_prefix']);
        $data['smtp_enabled'] = $data['smtp_enabled'] ? '1' : '0';
        $data['smtp_password'] = isset($data['smtp_password']) ? preg_replace('/\s+/', '', $data['smtp_password']) : null; // Gmail app passwords are shown with spaces
        $data['referral_sources'] = collect(preg_split('/\R/', (string) ($data['referral_sources'] ?? '')))->map(fn ($l) => trim($l))->filter()->unique()->take(50)->implode("\n");
        $this->settings->set($data);
        $this->audit->log('settings_updated', 'Updated general system settings', null, ['keys' => array_keys(collect($data)->except('smtp_password')->all())]);

        return $this->ok($this->settings->publicView(), 'Settings saved.');
    }

    public function updateBranding(Request $request): JsonResponse
    {
        $data = $request->validate([
            'brand_language' => ['required', Rule::in(['en', 'ne'])],
            'tagline_en' => ['nullable', 'string', 'max:160'],
            'tagline_ne' => ['nullable', 'string', 'max:160'],
            'watermark_size' => ['required', 'integer', 'min:80', 'max:900'],
            'watermark_opacity' => ['required', 'numeric', 'min:0.02', 'max:0.15'],
            'watermark_position' => ['required', Rule::in(['center', 'top-left', 'top-right', 'bottom-left', 'bottom-right'])],
        ]);
        $this->settings->set($data);
        $this->audit->log('branding_updated', 'Updated system branding');

        return $this->ok(self::branding(), 'Branding saved.');
    }

    public function uploadImage(Request $request, string $kind): JsonResponse
    {
        abort_unless(in_array($kind, ['logo', 'watermark'], true), 404);
        $request->validate(['image' => ['required', 'file', FileStore::IMAGE_RULE]], ['image.mimes' => 'Upload a JPG, PNG or WEBP image.', 'image.max' => 'The image must be 5 MB or smaller.']);
        $path = $this->files->put($request->file('image'), 'branding');
        if ($kind === 'logo') {
            $rehab = $this->current->require();
            $this->files->delete($rehab->logo_path);
            $rehab->update(['logo_path' => $path]);
        } else {
            $this->files->delete($this->settings->get('watermark_path'));
            $this->settings->set(['watermark_path' => $path]);
        }
        $this->audit->log('branding_' . $kind . '_uploaded', 'Uploaded a new ' . $kind);

        return $this->ok(self::branding(), ucfirst($kind) . ' saved.');
    }

    public function deleteImage(string $kind): JsonResponse
    {
        abort_unless(in_array($kind, ['logo', 'watermark'], true), 404);
        if ($kind === 'logo') {
            $rehab = $this->current->require();
            $this->files->delete($rehab->logo_path);
            $rehab->update(['logo_path' => null]);
        } else {
            $this->files->delete($this->settings->get('watermark_path'));
            $this->settings->set(['watermark_path' => '']);
        }
        $this->audit->log('branding_' . $kind . '_removed', 'Removed the ' . $kind);

        return $this->ok(self::branding(), ucfirst($kind) . ' removed.');
    }

    /** Logo and watermark images, for any signed-in user of the rehab. */
    public function image(string $kind): StreamedResponse
    {
        abort_unless(in_array($kind, ['logo', 'watermark'], true), 404);
        $path = $kind === 'logo' ? $this->current->require()->logo_path : $this->settings->get('watermark_path');

        return $this->files->response($path ?: null, $kind);
    }

    /** Branding the app layout needs (also sent with the signed-in profile). */
    public static function branding(): array
    {
        $current = app(CurrentRehab::class);
        $rehab = $current->get();
        if (! $rehab) {
            return [];
        }
        $s = app(SettingsService::class)->all();
        $v = $rehab->updated_at?->timestamp;

        return [
            'language' => $s['brand_language'],
            'name' => $s['brand_language'] === 'ne' && $rehab->name_ne ? $rehab->name_ne : $rehab->name,
            'tagline' => $s['brand_language'] === 'ne' ? $s['tagline_ne'] : $s['tagline_en'],
            'tagline_en' => $s['tagline_en'], 'tagline_ne' => $s['tagline_ne'],
            'logo_url' => $rehab->logo_path ? ('/api/branding/logo') . '?v=' . $v : null,
            'watermark_url' => $s['watermark_path'] ? ('/api/branding/watermark') . '?v=' . md5($s['watermark_path']) : null,
            'watermark_size' => (int) $s['watermark_size'], 'watermark_opacity' => (float) $s['watermark_opacity'],
            'watermark_position' => $s['watermark_position'],
        ];
    }
}
