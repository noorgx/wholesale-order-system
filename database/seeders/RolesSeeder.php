<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Staff roles and what each may do. Customer users have no role: policies scope them to their customer. */
class RolesSeeder extends Seeder
{
    public const MATRIX = [
        'admin' => ['*'],
        'sales' => ['orders.view-all', 'orders.approve', 'orders.cancel-any', 'customers.manage', 'catalog.manage', 'invoices.view', 'reports.view'],
        'warehouse' => ['orders.view-all', 'orders.fulfil', 'stock.manage'],
        'accounts' => ['orders.view-all', 'invoices.view', 'invoices.manage', 'reports.view'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = collect(self::MATRIX)->flatten()->reject(fn ($p) => $p === '*')->unique()->values();
        foreach ($all as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (self::MATRIX as $role => $perms) {
            Role::findOrCreate($role, 'web')->syncPermissions($perms === ['*'] ? $all->all() : $perms);
        }
    }
}
