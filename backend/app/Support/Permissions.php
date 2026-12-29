<?php

namespace App\Support;

/**
 * The complete permission catalogue for staff inside a rehab. Roles are built from these.
 * The frontend menu and every API route check the same keys, so a role only sees what it may use.
 */
final class Permissions
{
    public const REHAB_ADMIN_ROLE = 'Rehab Admin';

    /** @return array<string, array{label: string, permissions: array<string, string>}> */
    public static function groups(): array
    {
        return [
            'patients' => ['label' => 'Patients', 'permissions' => [
                'patients.view' => 'View patient records, profiles, files and admission history',
                'patients.manage' => 'Register and update patients, upload files, start returning treatment, upgrade category and discharge',
                'patients.delete' => 'Permanently delete patient records and their files (only patients with no account entries)',
            ]],
            'accounts' => ['label' => 'Patient accounts', 'permissions' => [
                'accounts.view' => 'Search patient accounts and view charges, payments and balances',
                'accounts.manage' => 'Record patient charges and installment payments',
            ]],
            'expenses' => ['label' => 'Expenses', 'permissions' => [
                'expenses.view' => 'View expense records and monthly summaries',
                'expenses.manage' => 'Record expenses and add expense categories',
            ]],
            'administration' => ['label' => 'Administration', 'permissions' => [
                'staff.manage' => 'Register, edit, activate and reset staff accounts',
                'roles.manage' => 'Create custom roles and assign permissions',
                'settings.manage' => 'Change system settings, branding and email',
                'audit.view' => 'View the audit log',
            ]],
        ];
    }

    /** @return string[] */
    public static function all(): array
    {
        $keys = [];
        foreach (self::groups() as $group) {
            $keys = array_merge($keys, array_keys($group['permissions']));
        }

        return $keys;
    }
}
