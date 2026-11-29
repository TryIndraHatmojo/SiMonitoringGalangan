<?php

use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Create the built-in roles and make every existing account an Administrator.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (AccessControl::permissions() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        Role::findOrCreate(AccessControl::ADMIN_ROLE, 'web')->syncPermissions(AccessControl::permissions());
        Role::findOrCreate(AccessControl::DEFAULT_ROLE, 'web')->syncPermissions(array_keys(AccessControl::ASSIGNABLE));

        User::query()->each(fn (User $user) => $user->assignRole(AccessControl::ADMIN_ROLE));
    }

    public function down(): void
    {
        Role::query()->whereIn('name', [AccessControl::ADMIN_ROLE, AccessControl::DEFAULT_ROLE])->get()->each->delete();
        Permission::query()->whereIn('name', AccessControl::permissions())->get()->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
