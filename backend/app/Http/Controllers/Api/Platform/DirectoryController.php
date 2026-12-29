<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\Patient;
use App\Models\Rehab;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NepalAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read-only staff and patient directory for the platform owner, across all rehabs (grouped by rehab on screen).
 *
 * Kept deliberately narrow: identity, contact, role and admission facts only. Medical history, substance history,
 * intake notes, documents, photos and money are never sent here — those stay inside the rehab.
 * Opening a single patient's record is written to the platform audit log.
 */
class DirectoryController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    // ---------------------------------------------------------------- staff

    public function staff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rehab_id' => ['nullable', 'integer', 'exists:rehabs,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);
        $q = trim((string) ($data['q'] ?? ''));
        $status = $data['status'] ?? 'active';

        $staff = User::query()
            ->join('rehabs', 'rehabs.id', '=', 'users.rehab_id')
            ->whereNotNull('users.rehab_id')->where('users.is_platform_admin', false)
            ->when($data['rehab_id'] ?? null, fn ($w, $id) => $w->where('users.rehab_id', $id))
            ->when($status === 'active', fn ($w) => $w->where('users.is_active', true))
            ->when($status === 'inactive', fn ($w) => $w->where('users.is_active', false))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('users.name', 'like', "%{$q}%")
                ->orWhere('users.email', 'like', "%{$q}%")->orWhere('users.staff_code', 'like', "%{$q}%")
                ->orWhere('users.phone', 'like', "%{$q}%")))
            ->orderBy('rehabs.name')->orderBy('users.name')
            ->select('users.*')
            ->with('rehab:id,name,code,status')
            ->paginate($this->perPage());

        $roles = $this->roleNames(collect($staff->items())->pluck('id')->all());

        return $this->paginated($staff, fn (User $u) => $this->presentStaff($u, $roles[$u->id] ?? []));
    }

    public function staffShow(User $user): JsonResponse
    {
        abort_if($user->is_platform_admin || ! $user->rehab_id, 404);
        $user->load('rehab:id,name,code,status');

        return $this->ok($this->presentStaff($user, $this->roleNames([$user->id])[$user->id] ?? [], true));
    }

    // ------------------------------------------------------------- patients

    public function patients(Request $request): JsonResponse
    {
        $data = $request->validate([
            'rehab_id' => ['nullable', 'integer', 'exists:rehabs,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:in_treatment,discharged,all'],
        ]);
        $q = trim((string) ($data['q'] ?? ''));
        $status = $data['status'] ?? 'all';

        $patients = Patient::query()->withoutGlobalScope('rehab')
            ->join('rehabs', 'rehabs.id', '=', 'patients.rehab_id')
            ->when($data['rehab_id'] ?? null, fn ($w, $id) => $w->where('patients.rehab_id', $id))
            ->when($status !== 'all', fn ($w) => $w->where('patients.status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('patients.full_name', 'like', "%{$q}%")
                ->orWhere('patients.patient_code', 'like', "%{$q}%")->orWhere('patients.phone', 'like', "%{$q}%")))
            ->orderBy('rehabs.name')->orderByDesc('patients.id')
            ->select('patients.*')
            ->with(['rehab:id,name,code,status', 'currentAdmission' => fn ($a) => $a->withoutGlobalScope('rehab')])
            ->paginate($this->perPage());

        return $this->paginated($patients, fn (Patient $p) => $this->presentPatient($p));
    }

    public function patientShow(int $patient): JsonResponse
    {
        $p = Patient::query()->withoutGlobalScope('rehab')
            ->with(['rehab:id,name,code,status', 'currentAdmission' => fn ($a) => $a->withoutGlobalScope('rehab')])
            ->findOrFail($patient);

        $admissions = Admission::query()->withoutGlobalScope('rehab')
            ->where('rehab_id', $p->rehab_id)->where('patient_id', $p->id)
            ->orderByDesc('treatment_number')->get()
            ->map(fn (Admission $a) => $this->presentAdmission($a));

        $this->audit->log('platform_patient_viewed', 'Viewed patient ' . $p->patient_code . ' (' . $p->rehab?->name . ')', $p, ['rehab_id' => $p->rehab_id]);

        return $this->ok($this->presentPatient($p) + [
            'dob_bs' => $p->dob_bs,
            'blood_group' => $p->blood_group,
            'email' => $p->email,
            'address_text' => NepalAddress::format($p->local_level_code, $p->ward_number, $p->tole),
            'referred_by' => $p->referred_by,
            'responsible' => [
                'name' => $p->responsible_name,
                'relationship' => $p->responsible_relationship,
                'phone' => $p->responsible_phone,
                'telephone' => $p->responsible_telephone,
                'address_text' => NepalAddress::format($p->responsible_local_level_code, $p->responsible_ward_number, $p->responsible_tole),
            ],
            'registered_at' => $p->created_at?->toIso8601String(),
            'admissions' => $admissions,
        ]);
    }

    // -------------------------------------------------------------- helpers

    /** Role names per user, read through the pivot (spatie's relation is team-filtered and the platform has no team). */
    private function roleNames(array $userIds): array
    {
        if (! $userIds) {
            return [];
        }

        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', User::class)
            ->whereIn('model_has_roles.model_id', $userIds)
            ->whereColumn('roles.rehab_id', 'model_has_roles.rehab_id')
            ->get(['model_has_roles.model_id', 'roles.name'])
            ->groupBy('model_id')
            ->map(fn ($rows) => $rows->pluck('name')->values()->all())
            ->all();
    }

    private function presentRehab(?Rehab $r): ?array
    {
        return $r ? ['id' => $r->id, 'name' => $r->name, 'code' => $r->code, 'status' => $r->status] : null;
    }

    private function presentStaff(User $u, array $roles, bool $full = false): array
    {
        $row = [
            'id' => $u->id,
            'rehab' => $this->presentRehab($u->rehab),
            'staff_code' => $u->staff_code,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'designation' => $u->designation,
            'roles' => $roles,
            'is_active' => (bool) $u->is_active,
            'two_factor_enabled' => $u->hasTwoFactorEnabled(),
            'locked' => $u->isLocked(),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
        ];
        if ($full) {
            $row += [
                'joining_date' => $u->joining_date?->format('Y-m-d'),
                'address_text' => NepalAddress::format($u->local_level_code, $u->ward_number, $u->tole),
                'must_change_password' => (bool) $u->must_change_password,
                'created_at' => $u->created_at?->toIso8601String(),
            ];
        }

        return $row;
    }

    private function presentPatient(Patient $p): array
    {
        return [
            'id' => $p->id,
            'rehab' => $this->presentRehab($p->rehab),
            'patient_code' => $p->patient_code,
            'full_name' => $p->full_name,
            'gender' => $p->gender,
            'age' => $p->age,
            'phone' => $p->phone,
            'status' => $p->status,
            'admission' => $p->currentAdmission ? $this->presentAdmission($p->currentAdmission) : null,
        ];
    }

    private function presentAdmission(Admission $a): array
    {
        return [
            'treatment_number' => $a->treatment_number,
            'program' => $a->program,
            'program_label' => Admission::PROGRAM_LABELS[$a->program] ?? $a->program,
            'category' => $a->category,
            'category_label' => Admission::CATEGORY_LABELS[$a->category] ?? $a->category,
            'status' => $a->status,
            'admission_date' => $a->admission_date?->format('Y-m-d'),
            'expected_discharge_date' => $a->expected_discharge_date?->format('Y-m-d'),
            'discharge_date' => $a->discharge_date?->format('Y-m-d'),
            'discharge_type' => $a->discharge_type,
        ];
    }
}
