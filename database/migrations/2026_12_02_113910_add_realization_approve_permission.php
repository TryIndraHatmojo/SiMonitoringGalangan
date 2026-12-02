<?php

use App\Support\AccessControl;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const string PERMISSION = 'realisasi.approve';

    /**
     * Create the approval permission. Only the Administrator role receives it; other roles get it from the Peran menu.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::findOrCreate(self::PERMISSION, 'web');
        Role::findOrCreate(AccessControl::ADMIN_ROLE, 'web')->givePermissionTo($permission);
        Role::findOrCreate(AccessControl::DEFAULT_ROLE, 'web')->revokePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', self::PERMISSION)->get()->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
