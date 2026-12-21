<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ReportDownloadPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::findOrCreate('post_travail.report.download', 'web');

        Role::query()
            ->where('guard_name', 'web')
            ->whereHas('permissions', fn ($query) => $query
                ->where('name', 'post_travail.view')
                ->where('guard_name', 'web'))
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
    }
}
