<?php

namespace App\Services;

use App\Models\RehabSetting;
use Illuminate\Support\Facades\Crypt;

/** Per-rehab settings (branding, numbering, referral options, SMTP). Secrets are stored encrypted. */
class SettingsService
{
    public const SECRET_KEYS = ['smtp_password'];

    public static function defaults(): array
    {
        return [
            'tagline_en' => 'Together for a healthier, drug-free and hopeful life',
            'tagline_ne' => 'स्वस्थ, लागूपदार्थमुक्त र आशावादी जीवनका लागि',
            'brand_language' => 'en',
            'staff_id_prefix' => 'ST',
            'staff_id_start' => '1',
            'patient_code_start' => '100001',
            'referral_sources' => "Self\nFamily\nFriend\nHospital / Doctor\nFormer patient",
            'watermark_path' => '',
            'watermark_size' => '320',
            'watermark_opacity' => '0.06',
            'watermark_position' => 'center',
            'smtp_enabled' => '0',
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => '587',
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_email' => '',
            'smtp_from_name' => '',
        ];
    }

    public function all(): array
    {
        $values = self::defaults();
        foreach (RehabSetting::query()->get(['key', 'value']) as $row) {
            $values[$row->key] = in_array($row->key, self::SECRET_KEYS, true) && $row->value
                ? $this->decrypt($row->value)
                : (string) $row->value;
        }

        return $values;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::defaults())) {
                continue;
            }
            $value = (string) ($value ?? '');
            if (in_array($key, self::SECRET_KEYS, true)) {
                if ($value === '') {
                    continue; // blank secret field means "keep current"
                }
                $value = Crypt::encryptString($value);
            }
            RehabSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    /** Settings safe to send to the browser (secrets reduced to a "set" flag). */
    public function publicView(): array
    {
        $all = $this->all();
        foreach (self::SECRET_KEYS as $key) {
            $all[$key . '_set'] = $all[$key] !== '';
            unset($all[$key]);
        }

        return $all;
    }

    private function decrypt(string $value): string
    {
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return '';
        }
    }
}
