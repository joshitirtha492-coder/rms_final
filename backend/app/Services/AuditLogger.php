<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PlatformAuditLog;
use App\Support\CurrentRehab;
use Illuminate\Database\Eloquent\Model;

/** Writes "who did what, to which record, from where" rows. Never stores passwords, tokens or file contents. */
class AuditLogger
{
    private const REDACT = ['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'smtp_password', 'idempotency_key'];

    public function __construct(private CurrentRehab $current) {}

    public function log(string $action, string $description, ?Model $subject = null, array $properties = [], ?int $userId = null): void
    {
        $request = request();
        $row = [
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => mb_substr($description, 0, 255),
            'properties' => $properties ? $this->redact($properties) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 255),
        ];

        if ($this->current->check()) {
            AuditLog::query()->create($row);
        } else {
            PlatformAuditLog::query()->create($row + ['rehab_id' => $properties['rehab_id'] ?? null]);
        }
    }

    /** Changed fields of an updated model, before → after, with secrets removed. */
    public function changes(Model $model): array
    {
        $changes = [];
        foreach ($model->getChanges() as $key => $after) {
            if (in_array($key, ['updated_at'], true)) {
                continue;
            }
            $changes[$key] = ['from' => $model->getOriginal($key), 'to' => $after];
        }

        return $this->redact($changes);
    }

    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array($key, self::REDACT, true)) {
                $data[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            } elseif ($value instanceof \DateTimeInterface) {
                $data[$key] = $value->format('Y-m-d H:i:s');
            }
        }

        return $data;
    }
}
