<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $roles = Role::forCurrentRehab()->with('permissions:id,name')->orderBy('name')->get()
            ->map(fn (Role $r) => [
                'id' => $r->id, 'name' => $r->name, 'users_count' => self::userCount($r),
                'is_system' => $r->name === Permissions::REHAB_ADMIN_ROLE,
                'permissions' => $r->permissions->pluck('name')->values(),
            ]);

        return $this->ok(['roles' => $roles, 'catalogue' => Permissions::groups()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions($data['permissions']);
        $this->audit->log('role_created', 'Created role ' . $role->name, $role, ['permissions' => $data['permissions']]);

        return $this->created(['id' => $role->id], 'Role created.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $role = Role::forCurrentRehab()->findOrFail($id);
        if ($role->name === Permissions::REHAB_ADMIN_ROLE) {
            throw ValidationException::withMessages(['name' => 'The Rehab Admin role always has every permission and cannot be changed.']);
        }
        $data = $this->validated($request, $role);
        $before = $role->permissions->pluck('name')->all();
        $role->update(['name' => $data['name']]);
        $role->syncPermissions($data['permissions']);
        $this->audit->log('role_updated', 'Updated role ' . $role->name, $role, ['from' => $before, 'to' => $data['permissions']]);

        return $this->ok(null, 'Role saved. Changes apply to its staff immediately.');
    }

    public function destroy(int $id): JsonResponse
    {
        $role = Role::forCurrentRehab()->findOrFail($id);
        $role->users_count = self::userCount($role);
        if ($role->name === Permissions::REHAB_ADMIN_ROLE) {
            throw ValidationException::withMessages(['name' => 'The Rehab Admin role cannot be deleted.']);
        }
        if ($role->users_count > 0) {
            throw ValidationException::withMessages(['name' => 'Move the ' . $role->users_count . ' staff member(s) to another role before deleting this one.']);
        }
        $this->audit->log('role_deleted', 'Deleted role ' . $role->name, $role);
        $role->delete();

        return $this->ok(null, 'Role deleted.');
    }

    private static function userCount(Role $role): int
    {
        return \Illuminate\Support\Facades\DB::table('model_has_roles')->where('role_id', $role->id)->where('rehab_id', $role->rehab_id)->count();
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $rehabId = app(\App\Support\CurrentRehab::class)->id();

        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::notIn([Permissions::REHAB_ADMIN_ROLE]),
                Rule::unique('roles', 'name')->where('rehab_id', $rehabId)->ignore($role?->id)],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
        ], ['name.unique' => 'A role with this name already exists.', 'name.not_in' => 'That name is reserved.']);
    }
}
