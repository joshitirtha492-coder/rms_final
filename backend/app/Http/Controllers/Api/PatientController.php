<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\Document;
use App\Models\Patient;
use App\Models\PatientCategoryChange;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BsDate;
use App\Services\FileStore;
use App\Services\NepalAddress;
use App\Services\NumberingService;
use App\Services\PatientNotifier;
use App\Services\PatientUpgradeService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PatientController extends Controller
{
    /** Category upgrades only move forward, as in the original system. */
    private const UPGRADE_PATH = ['in_house' => ['out_house', 'volunteer_staff'], 'out_house' => ['volunteer_staff'], 'volunteer_staff' => []];

    public function __construct(private AuditLogger $audit, private PatientUpgradeService $upgrades) {}

    /** Patient Records: view (all / active / discharged), search, programme, category and referral filters. */
    public function index(Request $request): JsonResponse
    {
        $this->upgrades->processDue();
        $q = trim((string) $request->query('q', ''));
        $view = $request->query('view', 'all');
        $program = $request->query('program');
        $category = $request->query('category');
        $referral = trim((string) $request->query('referral', ''));

        $patients = Patient::query()
            ->with(['currentAdmission:id,patient_id,admission_date,expected_discharge_date,discharge_date,category,program,custom_days,treatment_number,status'])
            ->withCount('documents')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('full_name', 'like', "%{$q}%")->orWhere('patient_code', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('responsible_name', 'like', "%{$q}%")))
            ->when($view === 'active', fn ($w) => $w->where('status', 'in_treatment'))
            ->when($view === 'discharged', fn ($w) => $w->where('status', 'discharged'))
            ->when(isset(Admission::PROGRAMS[$program ?? '']), fn ($w) => $w->whereHas('currentAdmission', fn ($a) => $a->where('program', $program)))
            ->when(in_array($category, Admission::CATEGORIES, true), fn ($w) => $w->whereHas('currentAdmission', fn ($a) => $a->where('category', $category)))
            ->when($referral !== '', fn ($w) => $w->where('referred_by', $referral))
            ->orderByDesc('id')->paginate($this->perPage());

        $lastDischarge = Admission::query()->whereIn('patient_id', collect($patients->items())->pluck('id'))
            ->whereNotNull('discharge_date')->groupBy('patient_id')->selectRaw('patient_id, MAX(discharge_date) d')->pluck('d', 'patient_id');

        return $this->paginated($patients, function (Patient $p) use ($lastDischarge) {
            $a = $p->currentAdmission;
            $until = $a?->discharge_date ?? now();

            return [
                'id' => $p->id, 'patient_code' => $p->patient_code, 'full_name' => $p->full_name, 'phone' => $p->phone, 'email' => $p->email,
                'age' => $p->age, 'gender' => $p->gender, 'status' => $p->status, 'referred_by' => $p->referred_by,
                'responsible_name' => $p->responsible_name, 'responsible_relationship' => $p->responsible_relationship, 'responsible_phone' => $p->responsible_phone,
                'photo_url' => $p->photo_path ? ('/api/patients/' . $p->id . '/photo') . '?v=' . md5($p->photo_path) : null,
                'files_count' => $p->documents_count, 'created_at' => $p->created_at?->toIso8601String(),
                'last_discharge_date' => $lastDischarge[$p->id] ?? null,
                'admission' => $a ? [
                    'treatment_number' => $a->treatment_number, 'admission_date' => $a->admission_date?->format('Y-m-d'),
                    'expected_discharge_date' => $a->expected_discharge_date?->format('Y-m-d'), 'discharge_date' => $a->discharge_date?->format('Y-m-d'),
                    'program' => $a->program, 'custom_days' => $a->custom_days, 'category' => $a->category, 'status' => $a->status,
                    'days' => $a->admission_date ? (int) $a->admission_date->diffInDays($until) : null,
                ] : null,
            ];
        });
    }

    /** Choices for the registration form and filters. */
    public function options(SettingsService $settings): JsonResponse
    {
        $configured = collect(preg_split('/\R/', (string) $settings->get('referral_sources', '')))->map(fn ($l) => trim($l))->filter();
        $used = Patient::query()->whereNotNull('referred_by')->distinct()->orderBy('referred_by')->limit(100)->pluck('referred_by');

        return $this->ok([
            'referral_sources' => $configured->merge($used)->unique()->values(),
            'relationships' => Patient::RELATIONSHIPS,
            'programs' => Admission::PROGRAM_LABELS,
            'categories' => Admission::CATEGORY_LABELS,
            'discharge_types' => Admission::DISCHARGE_TYPES,
            'discharge_conditions' => Admission::DISCHARGE_CONDITIONS,
            'document_categories' => Document::PATIENT_CATEGORIES,
            'staff' => User::staff()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'designation']),
        ]);
    }

    /** Admission History: every admission and return, newest first. */
    public function admissions(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $program = $request->query('program');
        $status = $request->query('status');
        $rows = Admission::query()->with(['patient:id,patient_code,full_name,photo_path', 'assignedStaff:id,name', 'recorder:id,name'])
            ->when($q !== '', fn ($w) => $w->whereHas('patient', fn ($p) => $p->where(fn ($x) => $x->where('full_name', 'like', "%{$q}%")->orWhere('patient_code', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
            ->when(isset(Admission::PROGRAMS[$program ?? '']), fn ($w) => $w->where('program', $program))
            ->when(in_array($status, ['in_treatment', 'discharged'], true), fn ($w) => $w->where('status', $status))
            ->orderByDesc('admission_date')->orderByDesc('id')->paginate($this->perPage());

        return $this->paginated($rows, fn (Admission $a) => [
            'id' => $a->id, 'patient_id' => $a->patient_id, 'patient_code' => $a->patient?->patient_code, 'full_name' => $a->patient?->full_name,
            'photo_url' => $a->patient?->photo_path ? ('/api/patients/' . $a->patient_id . '/photo') . '?v=' . md5($a->patient->photo_path) : null,
            'treatment_number' => $a->treatment_number, 'admission_date' => $a->admission_date?->format('Y-m-d'), 'program' => $a->program,
            'custom_days' => $a->custom_days, 'status' => $a->status, 'category' => $a->category,
            'expected_discharge_date' => $a->expected_discharge_date?->format('Y-m-d'), 'discharge_date' => $a->discharge_date?->format('Y-m-d'),
            'assigned_staff' => $a->assignedStaff?->name, 'remarks' => $a->remarks, 'recorded_by' => $a->recorder?->name,
        ]);
    }

    public function store(Request $request, NumberingService $numbers, PatientNotifier $notifier): JsonResponse
    {
        $key = $request->validate(['idempotency_key' => ['nullable', 'string', 'max:64']])['idempotency_key'] ?? null;
        // Same form sent twice (double click, retry after a timeout): give back the patient from the first save.
        if ($key && ($existing = Patient::query()->where('idempotency_key', $key)->first())) {
            return $this->ok($existing->load('currentAdmission'), 'Patient registered with code ' . $existing->patient_code . '.');
        }
        $data = $this->validated($request);
        $adm = $this->admissionData($request);

        try {
            $patient = $this->createPatient($data, $adm, $numbers, $request, $key);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Two identical requests at the same moment: the second one loses the race and returns the first.
            $existing = $key ? Patient::query()->where('idempotency_key', $key)->first() : null;
            if (! $existing) {
                throw $e;
            }

            return $this->ok($existing->load('currentAdmission'), 'Patient registered with code ' . $existing->patient_code . '.');
        }
        $this->audit->log('patient_created', 'Registered patient ' . $patient->patient_code . ' ' . $patient->full_name, $patient);
        $notifier->registered($patient);

        return $this->created($patient->load('currentAdmission'), 'Patient registered with code ' . $patient->patient_code . '.');
    }

    private function createPatient(array $data, array $adm, NumberingService $numbers, Request $request, ?string $key): Patient
    {
        return DB::transaction(function () use ($data, $adm, $numbers, $request, $key) {
            $patient = Patient::query()->create($data + [
                'patient_code' => $numbers->patientCode(),
                'status' => 'in_treatment',
                'created_by' => $request->user()->id,
                'idempotency_key' => $key,
            ]);
            $admission = $patient->admissions()->create($adm + [
                'treatment_number' => 1,
                'status' => 'in_treatment',
                'expected_discharge_date' => $adm['expected_discharge_date'] ?? Admission::expectedDischarge($adm['admission_date'], $adm['program'], $adm['custom_days'] ?? null),
                'recorded_by' => $request->user()->id,
            ]);
            $patient->update(['current_admission_id' => $admission->id]);

            return $patient;
        });
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->upgrades->processDue($id);
        $user = $request->user();
        $patient = Patient::query()->with(['currentAdmission.assignedStaff:id,name', 'admissions.assignedStaff:id,name', 'admissions.discharger:id,name', 'admissions.recorder:id,name', 'categoryChanges.changer:id,name', 'creator:id,name'])->findOrFail($id);
        $this->audit->log('patient_viewed', 'Viewed patient ' . $patient->patient_code, $patient);
        $out = $patient->toArray();
        $out['address_text'] = NepalAddress::format($patient->local_level_code, $patient->ward_number, $patient->tole);
        $out['responsible_address_text'] = NepalAddress::format($patient->responsible_local_level_code, $patient->responsible_ward_number, $patient->responsible_tole);
        $out['photo_url'] = $patient->photo_path ? ('/api/patients/' . $patient->id . '/photo') . '?v=' . md5($patient->photo_path) : null;
        $out['documents'] = $patient->documents()->with('uploader:id,name')->latest()->get()->map(fn ($d) => DocumentController::present($d));
        $out['allowed_upgrades'] = $patient->status === 'in_treatment' ? (self::UPGRADE_PATH[$patient->currentAdmission?->category] ?? []) : [];
        $out['has_ledger'] = $patient->charges()->exists() || $patient->payments()->exists();
        if ($user->can('accounts.view')) {
            $charged = (float) $patient->charges()->sum('amount');
            $paid = (float) $patient->payments()->sum('amount');
            $out['account'] = ['charged' => round($charged, 2), 'paid' => round($paid, 2), 'balance' => round($charged - $paid, 2)];
        }

        return $this->ok($out);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $patient = Patient::query()->with('currentAdmission')->findOrFail($id);
        $patient->fill($this->validated($request) + ['updated_by' => $request->user()->id])->save();
        // Programme details of the current treatment are editable too (as on the original registration form).
        if ($patient->currentAdmission && $patient->status === 'in_treatment' && $request->has('program')) {
            $adm = $this->admissionData($request, $patient->currentAdmission);
            unset($adm['category']); // category changes go through the upgrade history
            $adm['expected_discharge_date'] = $adm['expected_discharge_date'] ?? Admission::expectedDischarge($adm['admission_date'], $adm['program'], $adm['custom_days'] ?? null);
            $patient->currentAdmission->update($adm);
        }
        $this->audit->log('patient_updated', 'Updated patient ' . $patient->patient_code, $patient, $this->audit->changes($patient));

        return $this->ok($patient->fresh('currentAdmission'), 'Patient details saved.');
    }

    /** Permanent delete, only when the patient has no account entries (the ledger is permanent). */
    public function destroy(Request $request, int $id, FileStore $files): JsonResponse
    {
        $patient = Patient::query()->findOrFail($id);
        if ($patient->charges()->exists() || $patient->payments()->exists()) {
            throw ValidationException::withMessages(['patient' => 'This patient has a permanent account ledger and cannot be deleted. Keep the financial history and discharge the patient instead.']);
        }
        $this->audit->log('patient_deleted', 'Permanently deleted patient ' . $patient->patient_code . ' ' . $patient->full_name, $patient);
        DB::transaction(function () use ($patient) {
            $patient->documents()->delete();
            $patient->update(['current_admission_id' => null]);
            $patient->delete();
        });
        $files->deleteFolder('patients/' . $patient->id);

        return $this->ok(null, 'Patient record and files permanently deleted.');
    }

    public function discharge(Request $request, int $id): JsonResponse
    {
        $patient = Patient::query()->with('currentAdmission')->findOrFail($id);
        $data = $request->validate([
            'discharge_date' => ['required', 'date', 'before_or_equal:today'],
            'discharge_type' => ['required', Rule::in(Admission::DISCHARGE_TYPES)],
            'discharge_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ] + $this->dischargeDetailRules(), $this->dischargeMessages());
        $admission = $patient->currentAdmission;
        if (! empty($data['follow_up_date']) && $data['follow_up_date'] < $data['discharge_date']) {
            throw ValidationException::withMessages(['follow_up_date' => 'Follow-up date cannot be before the discharge date.']);
        }
        if ($patient->status !== 'in_treatment' || ! $admission) {
            throw ValidationException::withMessages(['patient' => 'This patient is not currently in treatment.']);
        }
        if ($data['discharge_date'] < $admission->admission_date->format('Y-m-d')) {
            throw ValidationException::withMessages(['discharge_date' => 'Discharge date cannot be before the admission date.']);
        }
        DB::transaction(function () use ($patient, $admission, $data, $request) {
            $admission->update($data + ['status' => 'discharged', 'discharged_by' => $request->user()->id]);
            $patient->update(['status' => 'discharged', 'updated_by' => $request->user()->id]);
        });
        $this->audit->log('patient_discharged', 'Discharged patient ' . $patient->patient_code . ' (' . $data['discharge_type'] . ')', $patient);

        return $this->ok($patient->fresh('currentAdmission'), 'Patient discharged.');
    }

    /** Correct the discharge form of a finished treatment (details only; date and type stay as recorded unless changed here). */
    public function updateDischarge(Request $request, int $id, int $admissionId): JsonResponse
    {
        $patient = Patient::query()->findOrFail($id);
        $admission = $patient->admissions()->whereKey($admissionId)->firstOrFail();
        if ($admission->status !== 'discharged') {
            throw ValidationException::withMessages(['admission' => 'This treatment has not been discharged yet.']);
        }
        $data = $request->validate([
            'discharge_type' => ['required', Rule::in(Admission::DISCHARGE_TYPES)],
            'discharge_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ] + $this->dischargeDetailRules(), $this->dischargeMessages());
        if (! empty($data['follow_up_date']) && $data['follow_up_date'] < $admission->discharge_date->format('Y-m-d')) {
            throw ValidationException::withMessages(['follow_up_date' => 'Follow-up date cannot be before the discharge date.']);
        }
        $admission->update($data);
        $this->audit->log('discharge_updated', 'Updated discharge form of ' . $patient->patient_code . ' (treatment #' . $admission->treatment_number . ')', $patient, ['changes' => $this->audit->changes($admission)]);

        return $this->ok($admission->fresh(), 'Discharge form updated.');
    }

    private function dischargeMessages(): array
    {
        return ['handed_over_phone.regex' => 'Enter a valid phone number (digits, spaces, + or -).'];
    }

    private function dischargeDetailRules(): array
    {
        return [
            'discharge_condition' => ['nullable', Rule::in(Admission::DISCHARGE_CONDITIONS)],
            'discharge_summary' => ['nullable', 'string', 'max:5000'],
            'discharge_medications' => ['nullable', 'string', 'max:3000'],
            'discharge_advice' => ['nullable', 'string', 'max:3000'],
            'follow_up_date' => ['nullable', 'date'],
            'handed_over_to' => ['nullable', 'string', 'max:150'],
            'handed_over_relationship' => ['nullable', 'string', 'max:60'],
            'handed_over_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{6,40}$/'],
        ];
    }

    /** Start Returning Treatment: a new admission (treatment number +1) for a discharged patient. */
    public function readmit(Request $request, int $id): JsonResponse
    {
        $patient = Patient::query()->findOrFail($id);
        if ($patient->status !== 'discharged') {
            throw ValidationException::withMessages(['patient' => 'Only discharged patients can start a returning treatment.']);
        }
        $adm = $this->admissionData($request);
        $last = $patient->admissions()->max('discharge_date');
        if ($last && $adm['admission_date'] < $last) {
            throw ValidationException::withMessages(['admission_date' => 'The return date cannot be before the last discharge (' . $last . ').']);
        }
        $admission = DB::transaction(function () use ($patient, $adm, $request) {
            $admission = $patient->admissions()->create($adm + [
                'treatment_number' => (int) $patient->admissions()->max('treatment_number') + 1,
                'status' => 'in_treatment',
                'expected_discharge_date' => $adm['expected_discharge_date'] ?? Admission::expectedDischarge($adm['admission_date'], $adm['program'], $adm['custom_days'] ?? null),
                'recorded_by' => $request->user()->id,
            ]);
            $patient->update(['status' => 'in_treatment', 'current_admission_id' => $admission->id, 'updated_by' => $request->user()->id]);

            return $admission;
        });
        $this->audit->log('patient_readmitted', 'Returning treatment for ' . $patient->patient_code . ' (treatment #' . $admission->treatment_number . ')', $patient);

        return $this->ok($patient->fresh('currentAdmission'), 'Returning treatment started (treatment #' . $admission->treatment_number . ').');
    }

    /** Upgrade Treatment Category (forward only), recorded in upgrade history. */
    public function changeCategory(Request $request, int $id): JsonResponse
    {
        $patient = Patient::query()->with('currentAdmission')->findOrFail($id);
        $data = $request->validate(['category' => ['required', Rule::in(Admission::CATEGORIES)], 'reason' => ['nullable', 'string', 'max:2000']]);
        $admission = $patient->currentAdmission;
        if (! $admission || $patient->status !== 'in_treatment') {
            throw ValidationException::withMessages(['category' => 'Discharged patients cannot be upgraded.']);
        }
        if (! in_array($data['category'], self::UPGRADE_PATH[$admission->category] ?? [], true)) {
            throw ValidationException::withMessages(['category' => 'A patient can only be upgraded forward: In-house → Out-house → Volunteer staff.']);
        }
        DB::transaction(function () use ($patient, $admission, $data, $request) {
            PatientCategoryChange::query()->create(['patient_id' => $patient->id, 'admission_id' => $admission->id, 'from_category' => $admission->category, 'to_category' => $data['category'], 'source' => 'manual', 'reason' => $data['reason'] ?? null, 'changed_by' => $request->user()->id]);
            $admission->update(['category' => $data['category']]);
        });
        $this->audit->log('patient_category_changed', 'Upgraded ' . $patient->patient_code . ' to ' . $data['category'], $patient);

        return $this->ok($patient->fresh('currentAdmission'), 'Treatment category updated and recorded in upgrade history.');
    }

    private function admissionData(Request $request, ?Admission $current = null): array
    {
        $data = $request->validate([
            'admission_date' => ['required', 'date', 'before_or_equal:today'],
            'program' => ['required', Rule::in(array_keys(Admission::PROGRAMS))],
            'custom_days' => ['required_if:program,custom', 'nullable', 'integer', 'min:1', 'max:3650'],
            'expected_discharge_date' => ['nullable', 'date', 'after:admission_date'],
            'category' => [$current ? 'nullable' : 'required', Rule::in(Admission::CATEGORIES)],
            'monthly_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'assigned_staff_id' => ['nullable', 'integer', fn ($a, $v, $f) => $v && ! User::staff()->whereKey($v)->exists() ? $f('Choose a staff member of this rehab.') : null],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], ['custom_days.required_if' => 'Enter the custom duration in days.']);
        if (($data['program'] ?? '') !== 'custom') {
            $data['custom_days'] = null;
        }

        return $data;
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'dob_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'age' => ['required', 'integer', 'min:0', 'max:120'],
            'gender' => ['required', Rule::in(Patient::GENDERS)],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'citizenship_number' => ['nullable', 'string', 'max:40'],
            'province' => ['nullable', 'string', 'max:60'], 'district' => ['nullable', 'string', 'max:60'],
            'local_level_code' => ['nullable', 'digits:5'], 'ward_number' => ['nullable', 'integer', 'min:1', 'max:40'],
            'tole' => ['nullable', 'string', 'max:120'],
            'responsible_name' => ['required', 'string', 'max:150'],
            'responsible_relationship' => ['required', 'string', 'max:60'],
            'responsible_phone' => ['required', 'string', 'max:40'],
            'responsible_telephone' => ['nullable', 'string', 'max:40'],
            'responsible_province' => ['nullable', 'string', 'max:60'], 'responsible_district' => ['nullable', 'string', 'max:60'],
            'responsible_local_level_code' => ['nullable', 'digits:5'], 'responsible_ward_number' => ['nullable', 'integer', 'min:1', 'max:40'],
            'responsible_tole' => ['nullable', 'string', 'max:120'],
            'referred_by' => ['nullable', 'string', 'max:160'],
            'substance_history' => ['nullable', 'string', 'max:5000'],
            'medical_history' => ['nullable', 'string', 'max:5000'],
            'intake_notes' => ['nullable', 'string', 'max:5000'],
        ]);
        if (! empty($data['dob_bs'])) {
            $data['dob_ad'] = BsDate::toAd($data['dob_bs']);
            if (! $data['dob_ad']) {
                throw ValidationException::withMessages(['dob_bs' => 'Enter a valid BS date (YYYY-MM-DD).']);
            }
        } else {
            $data['dob_ad'] = null;
        }
        foreach (['' => 'address', 'responsible_' => 'responsible_address'] as $p => $key) {
            if (! empty($data[$p . 'local_level_code'])) {
                $err = NepalAddress::validate($data[$p . 'province'] ?? null, $data[$p . 'district'] ?? null, $data[$p . 'local_level_code'], isset($data[$p . 'ward_number']) ? (int) $data[$p . 'ward_number'] : null);
                if ($err) {
                    throw ValidationException::withMessages([$key => $err]);
                }
            }
        }

        return $data;
    }
}
