<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role di luar bawaan migrasi (Administrator dan Staf Proyek), disalin dari data yang sudah ada.
 */
class RoleSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    private const ROLES = [
        'PPIC' => ['ringkasan.view', 'proyek.manage', 'form-builder.manage', 'wbs.manage', 'rencana.manage'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions($permissions);
        }
    }
}
