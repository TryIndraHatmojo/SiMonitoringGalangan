<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoleRequest;
use App\Support\AccessControl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('roles/index', [
            'rows' => Role::query()->withCount(['permissions', 'users'])->orderBy('name')->get()->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
                'editable' => $role->name !== AccessControl::ADMIN_ROLE,
                'deletable' => ! AccessControl::isProtectedRole($role->name),
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            Role::create(['name' => $data['name'], 'guard_name' => 'web'])->syncPermissions($data['permissions'] ?? []);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peran ditambahkan.']);

        return to_route('roles.index');
    }

    public function edit(Role $role): Response
    {
        abort_if($role->name === AccessControl::ADMIN_ROLE, 403);

        return $this->form($role);
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        abort_if($role->name === AccessControl::ADMIN_ROLE, 403);
        $data = $request->validated();

        if (AccessControl::isProtectedRole($role->name) && $data['name'] !== $role->name) {
            throw ValidationException::withMessages(['name' => 'Nama peran bawaan tidak bisa diubah.']);
        }

        DB::transaction(function () use ($role, $data): void {
            $role->update(['name' => $data['name']]);
            $role->syncPermissions($data['permissions'] ?? []);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perubahan peran disimpan.']);

        return to_route('roles.index');
    }

    public function destroy(Role $role): RedirectResponse
    {
        if (AccessControl::isProtectedRole($role->name)) {
            throw ValidationException::withMessages(['delete' => 'Peran bawaan tidak bisa dihapus.']);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['delete' => 'Peran masih dipakai pengguna.']);
        }

        $role->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peran dihapus.']);

        return to_route('roles.index');
    }

    private function form(?Role $role = null): Response
    {
        return Inertia::render('roles/form', [
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
                'renamable' => ! AccessControl::isProtectedRole($role->name),
            ] : null,
            'options' => collect(AccessControl::ASSIGNABLE)
                ->map(fn (string $label, string $value): array => compact('value', 'label'))->values(),
        ]);
    }
}
