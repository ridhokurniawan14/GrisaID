<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Membuat hak akses & peran bawaan (config/rbac.php). Aman diulang:
 * hak akses peran yang SUDAH ADA tidak ditimpa. Semua akun staf yang belum punya peran dijadikan Superadmin
 * agar tidak terkunci dari panel (ubah dari menu Penugasan Peran).
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys((array) config('rbac.permissions')) as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach ((array) config('rbac.roles') as $name => [, $perms]) {
            $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);

            if ($role->wasRecentlyCreated && $perms) {
                $role->syncPermissions($perms);
            }
        }

        User::query()->where('account_type', 'staff')->get()->each(function (User $u): void {
            if ($u->roles()->count() === 0) {
                $u->assignRole((string) config('rbac.superadmin', 'superadmin'));
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
