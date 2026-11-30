<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PermissionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_accounts_get_the_default_role_without_data_master_access(): void
    {
        $user = User::factory()->create();

        $this->assertSame([AccessControl::DEFAULT_ROLE], $user->getRoleNames()->all());
        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('roles.index'))->assertForbidden();
    }

    #[TestWith(['get', 'workspace', ['builder']])]
    #[TestWith(['get', 'workspace', ['input']])]
    #[TestWith(['get', 'projects.index', []])]
    #[TestWith(['post', 'projects.store', []])]
    #[TestWith(['put', 'projects.formBuilder.update', [1]])]
    #[TestWith(['post', 'projects.period', [1]])]
    #[TestWith(['post', 'projects.periodPlan.preview', [1]])]
    #[TestWith(['post', 'projects.periodPlan.store', [1]])]
    #[TestWith(['patch', 'projects.update', [1, 1]])]
    public function test_menus_outside_the_role_are_forbidden(string $method, string $route, array $parameters): void
    {
        $this->actingAs($this->userWith(['ringkasan.view']))
            ->{$method}(route($route, $parameters))
            ->assertForbidden();
    }

    public function test_dashboard_sends_a_user_without_the_summary_to_an_allowed_menu(): void
    {
        $this->actingAs($this->userWith(['rencana.manage']))
            ->get(route('dashboard'))
            ->assertRedirect(route('workspace', ['section' => 'rencana']));
    }

    public function test_pages_receive_the_permissions_of_the_signed_in_user(): void
    {
        $this->actingAs($this->userWith(['ringkasan.view']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', ['ringkasan.view'])
                ->missing('auth.user.roles'));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', AccessControl::permissions()));
    }

    /** @param  list<string>  $permissions */
    private function userWith(array $permissions): User
    {
        $role = Role::create(['name' => 'Terbatas', 'guard_name' => 'web'])->syncPermissions($permissions);

        return User::factory()->create()->syncRoles($role);
    }
}
