<?php

namespace App\Support;

use App\Models\User;

class AccessControl
{
    public const string ADMIN_ROLE = 'Administrator';

    public const string DEFAULT_ROLE = 'Staf Proyek';

    /** Permissions that can be granted to any role from the Peran menu. */
    public const array ASSIGNABLE = [
        'ringkasan.view' => 'Ringkasan',
        'proyek.manage' => 'Proyek',
        'form-builder.manage' => 'Form Builder',
        'wbs.manage' => 'Struktur Pekerjaan dan Pengukuran Progres',
        'rencana.manage' => 'Perencanaan Progres Kurva S',
        'realisasi.manage' => 'Realisasi Progres Kurva S',
        'realisasi.approve' => 'Persetujuan Realisasi Progres',
    ];

    /** Data Master permissions, which only the Administrator role holds. */
    public const array ADMIN_ONLY = ['pengguna.manage', 'peran.manage'];

    /** Monitoring workspace sections and the permission each one requires. */
    public const array SECTIONS = [
        'ringkasan' => 'ringkasan.view',
        'builder' => 'form-builder.manage',
        'wbs' => 'wbs.manage',
        'rencana' => 'rencana.manage',
        'input' => 'realisasi.manage',
        'approval' => 'realisasi.approve',
        'baru' => 'proyek.manage',
    ];

    /** @return list<string> */
    public static function permissions(): array
    {
        return [...array_keys(self::ASSIGNABLE), ...self::ADMIN_ONLY];
    }

    /** @return list<string> */
    public static function permissionsFor(User $user): array
    {
        return $user->hasRole(self::ADMIN_ROLE)
            ? self::permissions()
            : $user->getAllPermissions()->pluck('name')->values()->all();
    }

    public static function isProtectedRole(string $role): bool
    {
        return in_array($role, [self::ADMIN_ROLE, self::DEFAULT_ROLE], true);
    }

    public static function isLastAdmin(User $user): bool
    {
        return $user->hasRole(self::ADMIN_ROLE) && User::role(self::ADMIN_ROLE)->count() === 1;
    }
}
