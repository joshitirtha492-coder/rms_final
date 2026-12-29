<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\Rehab;
use App\Models\Role;
use App\Models\User;
use App\Support\CurrentRehab;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Creates a new rehab with its defaults and first Rehab Admin, all in one transaction. */
class RehabProvisioner
{
    public function __construct(private CurrentRehab $current, private NumberingService $numbers) {}

    public static function syncPermissionCatalogue(): void
    {
        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param array $rehabData name, name_ne, code, email, phone, address, pan_vat_number
     * @param array $adminData name, email, phone, password
     */
    public function create(array $rehabData, array $adminData, User $creator): array
    {
        self::syncPermissionCatalogue();

        return DB::transaction(function () use ($rehabData, $adminData, $creator) {
            $rehab = Rehab::query()->create($rehabData + ['status' => 'active', 'created_by' => $creator->id]);

            return $this->current->runAs($rehab, function (Rehab $rehab) use ($adminData, $creator) {
                $role = Role::create(['name' => Permissions::REHAB_ADMIN_ROLE, 'guard_name' => 'web']);
                $role->syncPermissions(Permissions::all());

                foreach (ExpenseCategory::DEFAULTS as $name) {
                    ExpenseCategory::query()->create(['name' => $name, 'is_system' => true]);
                }

                $mustChange = array_key_exists('must_change_password', $adminData)
                    ? (bool) $adminData['must_change_password']
                    : empty($adminData['fixed_otp']);

                $admin = User::query()->create([
                    'rehab_id' => $rehab->id,
                    'staff_code' => $this->numbers->staffCode(),
                    'name' => $adminData['name'],
                    'username' => ! empty($adminData['username']) ? strtolower(trim($adminData['username'])) : null,
                    'email' => ! empty($adminData['email']) ? strtolower(trim($adminData['email'])) : null,
                    'phone' => $adminData['phone'] ?? null,
                    'designation' => 'Rehab Administrator',
                    'joining_date' => now()->toDateString(),
                    'password' => $adminData['password'],
                    'must_change_password' => $mustChange,
                    'created_by' => $creator->id,
                ]);
                if (! empty($adminData['fixed_otp'])) {
                    $admin->forceFill(['fixed_otp_hash' => Hash::make($adminData['fixed_otp'])])->save();
                }
                $admin->assignRole($role);

                return ['rehab' => $rehab, 'admin' => $admin];
            });
        });
    }
}
