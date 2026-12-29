<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NumberingService;
use App\Services\PasswordPolicy;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    private function present(User $u): array
    {
        return $u->only(['id', 'staff_code', 'name', 'email', 'phone', 'designation', 'is_active', 'last_login_at', 'locale', 'province', 'district', 'local_level_code', 'ward_number', 'tole']) + [
            'address_text' => \App\Services\NepalAddress::format($u->local_level_code, $u->ward_number, $u->tole),
            'photo_url' => $u->photo_path ? ('/api/staff/' . $u->id . '/photo') . '?v=' . md5($u->photo_path) : null,
            'joining_date' => $u->joining_date?->format('Y-m-d'),
            'clean_date' => $u->clean_date?->format('Y-m-d'),
            'is_relapsed' => (bool) $u->is_relapsed,
            'relapsed_at' => $u->relapsed_at?->format('Y-m-d'),
            'roles' => $u->getRoleNames()->values(),
            'two_factor_enabled' => $u->hasTwoFactorEnabled(),
            'locked' => $u->isLocked(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $staff = User::staff()->with('roles')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('staff_code', 'like', "%{$q}%")))
            ->when($request->query('status') === 'inactive', fn ($w) => $w->where('is_active', false), fn ($w) => $request->query('status') === 'all' ? $w : $w->where('is_active', true))
            ->orderBy('name')->paginate($this->perPage());

        return $this->paginated($staff, fn (User $u) => $this->present($u));
    }

    /** Lightweight list for "assigned staff" pickers. */
    public function options(): JsonResponse
    {
        return $this->ok(User::staff()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'designation', 'staff_code']));
    }

    public function store(Request $request, NumberingService $numbers): JsonResponse
    {
        $data = $this->validated($request);
        $role = $this->assignableRole($request, $data['role']);
        $user = DB::transaction(function () use ($data, $role, $numbers, $request) {
            $user = User::query()->create(collect($data)->except(['role', 'password', 'password_confirmation'])->all() + [
                'rehab_id' => app(\App\Support\CurrentRehab::class)->id(),
                'staff_code' => $numbers->staffCode(),
                'email' => strtolower($data['email']),
                'password' => $data['password'],
                'must_change_password' => true,
                'created_by' => $request->user()->id,
            ]);
            $user->assignRole($role);

            return $user;
        });
        $this->audit->log('staff_created', 'Created staff account ' . $user->email . ' (' . $role->name . ')', $user);

        return $this->created($this->present($user->load('roles')), 'Staff account created. They must change the temporary password at first sign-in.');
    }

    public function show(int $id): JsonResponse
    {
        return $this->ok($this->present(User::staff()->with('roles')->findOrFail($id)));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::staff()->findOrFail($id);
        $data = $this->validated($request, $user);
        $role = $this->assignableRole($request, $data['role']);
        $this->guardLastAdmin($user, $role->name, (bool) $data['is_active']);
        if ($user->id === $request->user()->id && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
        }
        DB::transaction(function () use ($user, $data, $role) {
            $user->fill(collect($data)->except(['role', 'password', 'password_confirmation'])->all() + ['email' => strtolower($data['email'])])->save();
            $user->syncRoles([$role]);
            if (! $data['is_active']) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        });
        $this->audit->log('staff_updated', 'Updated staff account ' . $user->email, $user, $this->audit->changes($user));

        return $this->ok($this->present($user->fresh()->load('roles')), 'Staff account saved.');
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $user = User::staff()->findOrFail($id);
        if ($user->isRehabAdmin() && ! $request->user()->isRehabAdmin()) {
            abort(403, 'Only a Rehab Admin can reset another admin.');
        }
        $data = $request->validate(['password' => ['required', 'confirmed', PasswordPolicy::rule()]]);
        $user->forceFill(['password' => $data['password'], 'must_change_password' => true, 'failed_login_attempts' => 0, 'locked_until' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $this->audit->log('staff_password_reset', 'Set a temporary password for ' . $user->email, $user);

        return $this->ok(null, 'Temporary password set. They must change it at next sign-in.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'designation' => ['required', 'string', 'max:120'],
            'joining_date' => ['required', 'date', 'before_or_equal:today'],
            'clean_date' => ['nullable', 'date', 'before_or_equal:today'],
            'province' => ['nullable', 'string', 'max:60'], 'district' => ['nullable', 'string', 'max:60'],
            'local_level_code' => ['nullable', 'digits:5'], 'ward_number' => ['nullable', 'integer', 'min:1', 'max:40'],
            'tole' => ['nullable', 'string', 'max:120'],
            'role' => ['required', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => [$user ? 'prohibited' : 'required', 'confirmed', PasswordPolicy::rule()],
        ], ['email.unique' => 'This email is already used by another account on the platform.']) + ['is_active' => true];
        if (! empty($data['local_level_code'])) {
            $err = \App\Services\NepalAddress::validate($data['province'] ?? null, $data['district'] ?? null, $data['local_level_code'], isset($data['ward_number']) ? (int) $data['ward_number'] : null);
            if ($err) {
                throw ValidationException::withMessages(['address' => $err]);
            }
        }

        return $data;
    }

    /** Staff managers may only hand out roles whose permissions they hold themselves (no privilege escalation). */
    private function assignableRole(Request $request, string $name): Role
    {
        $role = Role::forCurrentRehab()->where('name', $name)->first();
        if (! $role) {
            throw ValidationException::withMessages(['role' => 'Choose a valid role.']);
        }
        $actor = $request->user();
        if (! $actor->isRehabAdmin()) {
            $missing = $role->permissions->pluck('name')->diff($actor->getAllPermissions()->pluck('name'));
            if ($role->name === Permissions::REHAB_ADMIN_ROLE || $missing->isNotEmpty()) {
                throw ValidationException::withMessages(['role' => 'You cannot assign a role with more access than your own.']);
            }
        }

        return $role;
    }

    private function guardLastAdmin(User $user, string $newRole, bool $active): void
    {
        if (! $user->isRehabAdmin() || ($newRole === Permissions::REHAB_ADMIN_ROLE && $active)) {
            return;
        }
        $admins = User::staff()->where('is_active', true)->role(Permissions::REHAB_ADMIN_ROLE)->count();
        if ($admins <= 1) {
            throw ValidationException::withMessages(['role' => 'This is the only active Rehab Admin. Make someone else Rehab Admin first.']);
        }
    }
}
