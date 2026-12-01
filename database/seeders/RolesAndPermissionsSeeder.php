<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'orders.view',
        'orders.manage',
        'products.view',
        'products.manage',
        'categories.manage',
        'partners.manage',
        'users.manage',
        'users.manage-miticko',
        'statistics.view',
        'calendar.manage',
        'reports.manage',
        'invoices.view',
        'settings.manage',
        'impersonate',
    ];

    public const ROLE_PERMISSIONS = [
        'miticko-admin' => self::PERMISSIONS,
        'miticko-collaboratore' => [
            'orders.view',
            'orders.manage',
            'products.view',
            'products.manage',
            'categories.manage',
            'partners.manage',
            'users.manage',
            'statistics.view',
            'calendar.manage',
            'reports.manage',
            'invoices.view',
        ],
        'partner-admin' => [
            'orders.view',
            'orders.manage',
            'products.view',
            'products.manage',
            'partners.manage',
            'users.manage',
            'statistics.view',
            'calendar.manage',
            'reports.manage',
        ],
        'partner-collaboratore' => [
            'orders.view',
            'products.view',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (self::PERMISSIONS as $name) {
                Permission::findOrCreate($name, 'web');
            }

            foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
                $role = Role::findOrCreate($roleName, 'web');
                $role->syncPermissions($permissions);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
