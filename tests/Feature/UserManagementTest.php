<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    public function test_administrator_adds_a_verified_user_with_the_chosen_role(): void
    {
        $this->post(route('users.store'), $this->payload(['role' => AccessControl::ADMIN_ROLE]))
            ->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'budi@example.com')->sole();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('rahasia-123', $user->password));
        $this->assertSame([AccessControl::ADMIN_ROLE], $user->getRoleNames()->all());
    }

    public function test_editing_without_a_password_keeps_the_old_one(): void
    {
        $user = User::factory()->create();
        $password = $user->password;

        $this->put(route('users.update', $user), $this->payload(['password' => '', 'password_confirmation' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Budi', $user->refresh()->name);
        $this->assertSame($password, $user->password);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->post(route('users.store'), $this->payload(['email' => $this->admin->email, 'password_confirmation' => 'lain', 'role' => 'Tidak Ada']))
            ->assertSessionHasErrors(['email', 'password', 'role']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_validation_messages_are_written_in_indonesian(): void
    {
        $this->post(route('users.store'), $this->payload(['name' => '']))
            ->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
    }

    public function test_the_last_administrator_cannot_be_demoted_or_delete_itself(): void
    {
        $this->put(route('users.update', $this->admin), $this->payload())
            ->assertSessionHasErrors(['role' => 'Sisakan minimal satu Administrator.']);
        $this->delete(route('users.destroy', $this->admin))->assertSessionHasErrors('delete');
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('password');

        $this->assertTrue($this->admin->fresh()->hasRole(AccessControl::ADMIN_ROLE));
    }

    public function test_a_user_who_still_owns_projects_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        DB::table('projects')->insert([
            'user_id' => $user->id, 'code' => 'A', 'name' => 'Kapal', 'yard' => 'Galangan',
            'start' => '2026-01-01', 'end' => '2026-12-31', 'draft' => '[]',
        ]);

        $this->delete(route('users.destroy', $user))->assertSessionHasErrors(['delete' => 'Pengguna masih memiliki proyek.']);
        $this->assertModelExists($user);

        DB::table('projects')->delete();
        $this->delete(route('users.destroy', $user))->assertRedirect(route('users.index'));
        $this->assertModelMissing($user);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Budi', 'email' => 'budi@example.com', 'role' => AccessControl::DEFAULT_ROLE,
            'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123',
        ];
    }
}
