<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_administrator_creates_updates_and_deletes_a_role(): void
    {
        $this->post(route('roles.store'), ['name' => 'Pengawas', 'permissions' => ['ringkasan.view', 'wbs.manage']])
            ->assertRedirect(route('roles.index'));
        $role = Role::findByName('Pengawas');
        $this->assertEqualsCanonicalizing(['ringkasan.view', 'wbs.manage'], $role->permissions->pluck('name')->all());

        $this->put(route('roles.update', $role), ['name' => 'Inspektor'])->assertSessionHasNoErrors();
        $this->assertSame('Inspektor', $role->refresh()->name);
        $this->assertCount(0, $role->permissions);

        $this->delete(route('roles.destroy', $role))->assertRedirect(route('roles.index'));
        $this->assertModelMissing($role);
    }

    public function test_data_master_permissions_cannot_be_granted_to_another_role(): void
    {
        $this->post(route('roles.store'), ['name' => 'Pengawas', 'permissions' => ['pengguna.manage']])
            ->assertSessionHasErrors('permissions.0');

        $this->assertDatabaseMissing('roles', ['name' => 'Pengawas']);
    }

    public function test_built_in_roles_are_protected(): void
    {
        $admin = Role::findByName(AccessControl::ADMIN_ROLE);
        $default = Role::findByName(AccessControl::DEFAULT_ROLE);

        $this->put(route('roles.update', $admin), ['name' => 'Lain'])->assertForbidden();
        $this->put(route('roles.update', $default), ['name' => 'Lain'])->assertSessionHasErrors('name');
        $this->delete(route('roles.destroy', $admin))->assertSessionHasErrors('delete');
        $this->delete(route('roles.destroy', $default))->assertSessionHasErrors('delete');

        $this->assertModelExists($admin);
        $this->assertSame(AccessControl::DEFAULT_ROLE, $default->refresh()->name);
    }

    public function test_a_role_in_use_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'Pengawas', 'guard_name' => 'web']);
        User::factory()->create()->syncRoles($role);

        $this->delete(route('roles.destroy', $role))->assertSessionHasErrors(['delete' => 'Peran masih dipakai pengguna.']);

        $this->assertModelExists($role);
    }
}
