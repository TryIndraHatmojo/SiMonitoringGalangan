<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('users/index', [
            'rows' => User::query()->with('roles')->orderBy('name')->get()->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roles->first()?->name,
                'is_self' => $user->is($request->user()),
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            $user = new User(Arr::only($data, ['name', 'email', 'password']));
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->syncRoles($data['role']);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna ditambahkan.']);

        return to_route('users.index');
    }

    public function edit(User $user): Response
    {
        return $this->form($user);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();

        if ($data['role'] !== AccessControl::ADMIN_ROLE && AccessControl::isLastAdmin($user)) {
            throw ValidationException::withMessages(['role' => 'Sisakan minimal satu Administrator.']);
        }

        DB::transaction(function () use ($user, $data): void {
            $user->fill(Arr::only($data, ['name', 'email']));
            if (filled($data['password'] ?? null)) {
                $user->password = $data['password'];
            }
            $user->save();
            $user->syncRoles($data['role']);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perubahan pengguna disimpan.']);

        return to_route('users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['delete' => 'Akun yang sedang dipakai tidak bisa dihapus.']);
        }

        // Deleting an account cascades to its projects, so those must be removed deliberately first.
        if (DB::table('projects')->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['delete' => 'Pengguna masih memiliki proyek.']);
        }

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna dihapus.']);

        return to_route('users.index');
    }

    private function form(?User $user = null): Response
    {
        return Inertia::render('users/form', [
            'account' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roles->first()?->name,
            ] : null,
            'roles' => Role::query()->orderBy('name')->pluck('name'),
        ]);
    }
}
